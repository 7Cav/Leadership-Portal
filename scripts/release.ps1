<#
.SYNOPSIS
    Cuts a portal release: works out the next version from the labels of the pull requests merged since the last
    release, writes the release notes, publishes the release, then watches the build and deploy and checks that the
    live site reports the new version.

.DESCRIPTION
    The rules are in docs/versioning.md. In short:

      - The pull requests merged into the target branch since the last release tag decide the number. Any PR labelled
        `breaking` makes it a MAJOR, otherwise any `enhancement` a MINOR, otherwise a PATCH. Before 1.0.0 a breaking
        change bumps the MINOR and everything else the PATCH.
      - A planned milestone can raise the number to the one it plans (the next patch, minor or major), never lower it.
      - Every merged PR needs one of `bugfix` (or `bug`), `enhancement`, `documentation` or `dependencies`, and a
        `breaking` PR needs a "Breaking" section in its description saying what to do. Otherwise nothing is published.

    With -Plan it prints the version, the pull requests it is based on and the notes, writes the notes to a file you
    can edit and pass back with -NotesFile, and changes nothing.

    Without -Plan it publishes the GitHub release (which builds the image and deploys it), opens a pull request that
    adds the release to CHANGELOG.md, waits for the build and deploy, checks the live site's /version, and merges the
    changelog pull request once its checks pass.

    Needs git and the GitHub CLI (gh), signed in with rights to publish releases. Runs on Windows PowerShell 5.1 and
    PowerShell 7.

.PARAMETER Plan
    Print what would happen and change nothing.

.PARAMETER Target
    The branch to release from. Default develop. A hotfix is released from its own branch (hotfix/1.4.1).

.PARAMETER NotesFile
    Publish these notes instead of the generated ones, for example the file -Plan wrote, after editing it.

.PARAMETER SiteUrl
    The live portal's address, for the /version check. Defaults to the PORTAL_SITE_URL environment variable. Without
    one the check is skipped.

.PARAMETER Check
    Publish nothing: watch the build and deploy of the latest release and check the live site reports it.

.PARAMETER NoWait
    Publish and open the changelog pull request, then stop without waiting for the deploy or merging it.

.PARAMETER NoChangelog
    Leave CHANGELOG.md alone.

.PARAMETER Yes
    Publish without asking to confirm the version.

.EXAMPLE
    .\scripts\release.ps1 -Plan

.EXAMPLE
    .\scripts\release.ps1 -SiteUrl https://portal.example.org
#>
[CmdletBinding()]
param(
    [switch]$Plan,
    [string]$Target = 'develop',
    [string]$Develop = 'develop',
    [string]$Repo = '7Cav/Leadership-Portal',
    [string]$Remote = 'origin',
    [string]$NotesFile,
    [string]$SiteUrl = $env:PORTAL_SITE_URL,
    [switch]$Check,
    [switch]$NoWait,
    [switch]$NoChangelog,
    [switch]$Yes,
    [int]$DeployTimeoutMinutes = 45,
    [int]$SiteTimeoutMinutes = 10,
    [int]$ChecksTimeoutMinutes = 60,
    [int]$PollSeconds = 20
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version 2

# gh and git write UTF-8. Windows PowerShell would read it in the console's code page and mangle titles.
$previousOutputEncoding = [Console]::OutputEncoding
[Console]::OutputEncoding = New-Object System.Text.UTF8Encoding $false
$Utf8 = New-Object System.Text.UTF8Encoding $false
if ($PSVersionTable.PSVersion.Major -lt 6) {
    [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
}

$Kinds = [ordered]@{
    breaking = 'Breaking changes'
    new      = 'New'
    fix      = 'Fixed'
    other    = 'Other'
}

function Say([string]$Text = '') { Write-Host $Text }

function Fail([string]$Text) {
    throw $Text
}

# Runs a native tool and returns its standard output as one string. Stops on a non-zero exit unless it is listed in
# -Allow, and then returns $null. Arguments are passed as they are: none of them may hold quotes, which Windows
# PowerShell 5.1 drops on the way to a native program.
function Invoke-Tool {
    param([string]$Exe, [string[]]$Arguments, [int[]]$Allow = @())
    # The program itself, never a function of the same name (this script has one called Git).
    $program = @(Get-Command -Name $Exe -CommandType Application -ErrorAction Stop)[0]
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $output = & $program @Arguments 2>&1
        $code = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previous
    }
    $stdout = @($output | Where-Object { $_ -isnot [System.Management.Automation.ErrorRecord] } | ForEach-Object { [string]$_ })
    $stderr = @($output | Where-Object { $_ -is [System.Management.Automation.ErrorRecord] } | ForEach-Object { $_.ToString() })
    if ($code -ne 0) {
        if ($Allow -contains $code) { return $null }
        Fail ("$Exe $($Arguments -join ' ') failed (exit $code): " + (($stderr + $stdout) -join "`n"))
    }
    return ($stdout -join "`n")
}

function Git([string[]]$Arguments, [int[]]$Allow = @()) { Invoke-Tool -Exe 'git' -Arguments $Arguments -Allow $Allow }

function Api([string[]]$Arguments) {
    $text = Invoke-Tool -Exe 'gh' -Arguments (@('api') + $Arguments)
    if ($null -eq $text -or $text.Trim() -eq '') { return $null }
    return ($text | ConvertFrom-Json)
}

# POSTs (or PUTs) a JSON body from a temporary file, so no value travels as a command-line argument.
function Api-Send([string]$Method, [string]$Path, [hashtable]$Body) {
    $file = [IO.Path]::Combine([IO.Path]::GetTempPath(), 'release-' + [guid]::NewGuid().ToString('N') + '.json')
    try {
        [IO.File]::WriteAllText($file, ($Body | ConvertTo-Json -Depth 5), $Utf8)
        return Api @('--method', $Method, $Path, '--input', $file)
    } finally {
        Remove-Item -LiteralPath $file -ErrorAction SilentlyContinue
    }
}

function Has([object]$Object, [string]$Name) {
    return ($null -ne $Object) -and ($Object.PSObject.Properties.Name -contains $Name) -and ($null -ne $Object.$Name)
}

function Parse-Version([string]$Text) {
    if ($Text -notmatch '^(\d+)\.(\d+)\.(\d+)$') { return $null }
    return [pscustomobject]@{ Major = [int]$Matches[1]; Minor = [int]$Matches[2]; Patch = [int]$Matches[3]; Text = $Text }
}

function Compare-Version($A, $B) {
    foreach ($part in 'Major', 'Minor', 'Patch') {
        if ($A.$part -ne $B.$part) { return [Math]::Sign($A.$part - $B.$part) }
    }
    return 0
}

function Bump($Version, [string]$Part) {
    switch ($Part) {
        'major' { return Parse-Version ("{0}.0.0" -f ($Version.Major + 1)) }
        'minor' { return Parse-Version ("{0}.{1}.0" -f $Version.Major, ($Version.Minor + 1)) }
        default { return Parse-Version ("{0}.{1}.{2}" -f $Version.Major, $Version.Minor, ($Version.Patch + 1)) }
    }
}

# The highest release tag that is part of $Sha's history.
function Find-LastTag([string]$Sha) {
    $tags = @((Git @('tag', '--list')) -split "`n" | ForEach-Object { Parse-Version $_.Trim() } | Where-Object { $_ })
    $sorted = @($tags | Sort-Object -Property Major, Minor, Patch -Descending)
    foreach ($tag in $sorted) {
        if ($null -ne (Git @('merge-base', '--is-ancestor', "refs/tags/$($tag.Text)", $Sha) -Allow @(1))) { return $tag }
    }
    return $null
}

# The pull requests merged on the first-parent line of $Range: "Merge pull request #N" merges and squash merges
# ending in "(#N)". Commits that came in any other way are returned apart, as they carry no labels.
function Find-MergedPulls([string]$Range) {
    $log = Git @('log', '--first-parent', '--format=%H%x09%s', $Range)
    $numbers = New-Object System.Collections.Generic.List[int]
    $direct = New-Object System.Collections.Generic.List[string]
    foreach ($line in ($log -split "`n")) {
        if ($line.Trim() -eq '') { continue }
        $sha, $subject = $line -split "`t", 2
        if ($subject -match '^Merge pull request #(\d+) ') { $numbers.Add([int]$Matches[1]) }
        elseif ($subject -match '\(#(\d+)\)\s*$') { $numbers.Add([int]$Matches[1]) }
        else { $direct.Add(('{0} {1}' -f $sha.Substring(0, 8), $subject)) }
    }
    $ordered = @($numbers | Sort-Object -Unique)
    return [pscustomobject]@{ Numbers = $ordered; Direct = @($direct) }
}

function Kind-Of($Labels) {
    if ($Labels -contains 'breaking') { return 'breaking' }
    if ($Labels -contains 'enhancement') { return 'new' }
    if ($Labels -contains 'bugfix' -or $Labels -contains 'bug') { return 'fix' }
    if ($Labels -contains 'documentation' -or $Labels -contains 'dependencies') { return 'other' }
    return $null
}

# "bugfix: the regiment reads 7Cav" -> "The regiment reads 7Cav". A security title keeps its word: "Security: ...".
function Clean-Title([string]$Title) {
    $text = $Title.Trim()
    $security = $false
    if ($text -match '^(?<type>[A-Za-z]+)(\([^)]*\))?!?:\s*(?<rest>.+)$') {
        $type = $Matches['type'].ToLowerInvariant()
        if (@('bugfix', 'enhancement', 'security', 'docs', 'doc', 'feat', 'fix', 'chore', 'revert', 'perf', 'refactor', 'test', 'build', 'ci', 'style') -contains $type) {
            $security = ($type -eq 'security')
            $text = $Matches['rest'].Trim()
        }
    }
    if ($text.Length -gt 0) { $text = $text.Substring(0, 1).ToUpperInvariant() + $text.Substring(1) }
    if ($security) { $text = 'Security: ' + $text }
    return $text.TrimEnd('.')
}

# The text of the description's "Breaking" section (a heading that starts with "Breaking"), up to the next heading.
function Breaking-Section([string]$Body) {
    if ([string]::IsNullOrWhiteSpace($Body)) { return $null }
    $lines = $Body -split "\r?\n"
    $found = $false
    $out = New-Object System.Collections.Generic.List[string]
    foreach ($line in $lines) {
        if ($line -match '^#{1,6}\s+(.*)$') {
            if ($found) { break }
            if ($Matches[1].Trim() -match '^Breaking') { $found = $true }
            continue
        }
        if ($found) { $out.Add($line) }
    }
    $text = ($out -join "`n").Trim()
    if ($text -eq '') { return $null }
    return $text
}

function Notes-For($Pulls) {
    $sections = New-Object System.Collections.Generic.List[string]
    foreach ($kind in $Kinds.Keys) {
        $items = @($Pulls | Where-Object { $_.Kind -eq $kind })
        if ($items.Count -eq 0) { continue }
        $lines = New-Object System.Collections.Generic.List[string]
        $lines.Add("## $($Kinds[$kind])")
        $lines.Add('')
        foreach ($pull in $items) {
            $lines.Add(('- {0} (#{1}).' -f $pull.Text, $pull.Number))
            if ($kind -eq 'breaking' -and $pull.WhatToDo) {
                foreach ($todo in ($pull.WhatToDo -split "`n")) {
                    if ($todo.Trim() -eq '') { $lines.Add('') } else { $lines.Add('  ' + $todo.TrimEnd()) }
                }
            }
        }
        $sections.Add(($lines -join "`n"))
    }
    return (($sections -join "`n`n") + "`n")
}

function Write-Text([string]$Path, [string]$Text) {
    [IO.File]::WriteAllText($Path, $Text.Replace("`r`n", "`n"), $Utf8)
}

function Read-Text([string]$Path) {
    return [IO.File]::ReadAllText((Resolve-Path -LiteralPath $Path).ProviderPath, $Utf8).Replace("`r`n", "`n")
}

# Dates as the portal writes them: 15DEC26.
function Cav-Date([datetime]$Date) {
    return $Date.ToString('dd', [Globalization.CultureInfo]::InvariantCulture) + $Date.ToString('MMM', [Globalization.CultureInfo]::InvariantCulture).ToUpperInvariant() + $Date.ToString('yy', [Globalization.CultureInfo]::InvariantCulture)
}

# CHANGELOG.md with the release's notes as the newest section, its headings one level down.
function Changelog-With([string]$Current, [string]$Version, [string]$Notes, [datetime]$Date) {
    $body = (($Notes.Trim() -split "`n") | ForEach-Object { if ($_ -match '^#{1,5}\s') { '#' + $_ } else { $_ } }) -join "`n"
    $section = "## $Version ($(Cav-Date $Date))`n`n$body`n"
    if ([string]::IsNullOrWhiteSpace($Current)) {
        $Current = "# Changelog`n`nEvery release of the portal, newest first. The release script adds each one (docs/versioning.md).`n"
    }
    $lines = $Current.Replace("`r`n", "`n") -split "`n"
    for ($i = 0; $i -lt $lines.Count; $i++) {
        if ($lines[$i] -match '^## ') {
            if ($i -eq 0) { return "$section`n" + (($lines -join "`n").TrimEnd()) + "`n" }
            $head = ($lines[0..($i - 1)] -join "`n").TrimEnd()
            $rest = ($lines[$i..($lines.Count - 1)] -join "`n").TrimEnd()
            return "$head`n`n$section`n$rest`n"
        }
    }
    return ($Current.TrimEnd() + "`n`n$section")
}

function Wait-Until([string]$What, [int]$Minutes, [scriptblock]$Probe) {
    $deadline = (Get-Date).AddMinutes($Minutes)
    while ($true) {
        $result = & $Probe
        if ($null -ne $result) { return $result }
        if ((Get-Date) -gt $deadline) { Fail "Gave up waiting for $What after $Minutes minutes." }
        Start-Sleep -Seconds $PollSeconds
    }
}

# The build and deploy run the release started, once it has finished. Stops when it did not succeed.
function Watch-Deploy([string]$Version, [string]$Sha) {
    Say "Waiting for the build and deploy of $Version ..."
    $run = Wait-Until "the release build of $Version to start" 10 {
        $runs = Api @("repos/$Repo/actions/workflows/build_and_push.yml/runs?event=release&per_page=20")
        $match = @($runs.workflow_runs | Where-Object { $_.head_branch -eq $Version -or $_.head_sha -eq $Sha })
        if ($match.Count -gt 0) { $match[0] } else { $null }
    }
    Say "  run: $($run.html_url)"
    $done = Wait-Until "the release build of $Version to finish" $DeployTimeoutMinutes {
        $current = Api @("repos/$Repo/actions/runs/$($run.id)")
        if ($current.status -eq 'completed') { $current } else { $null }
    }
    $jobs = Api @("repos/$Repo/actions/runs/$($run.id)/jobs")
    foreach ($job in @($jobs.jobs)) { Say ("  {0}: {1}" -f $job.name, $job.conclusion) }
    if ($done.conclusion -ne 'success') { Fail "The build and deploy of $Version ended $($done.conclusion): $($run.html_url)" }
    Say "  Built and deployed."
}

# Waits until the live site's /version reports $Version.
function Check-Site([string]$Version) {
    if ([string]::IsNullOrWhiteSpace($SiteUrl)) {
        Say 'No -SiteUrl (or PORTAL_SITE_URL): skipped the live check.'
        return
    }
    $url = $SiteUrl.TrimEnd('/') + '/version'
    Say "Checking $url reports $Version ..."
    $state = @{ last = '' }
    $seen = Wait-Until "$url to report $Version" $SiteTimeoutMinutes {
        try {
            $response = Invoke-WebRequest -Uri ($url + '?t=' + [DateTime]::UtcNow.Ticks) -UseBasicParsing -TimeoutSec 20
            $content = $response.Content
            if ($content -is [byte[]]) { $content = $Utf8.GetString($content) }
            $reported = [string](($content | ConvertFrom-Json).version)
            if ($reported -ne $state.last) { Say "  live site reports: $reported"; $state.last = $reported }
            if ($reported -eq $Version) { $reported } else { $null }
        } catch {
            Say "  not answering yet: $($_.Exception.Message)"
            $null
        }
    }
    Say "  The live site runs $seen."
}

# Opens the pull request that adds the release to CHANGELOG.md, on top of the develop branch as it is now. Returns it.
function Open-ChangelogPull([string]$Version, [string]$Notes) {
    $base = Git @('rev-parse', "refs/remotes/$Remote/$Develop")
    $current = Git @('show', "${base}:CHANGELOG.md") -Allow @(128)
    $text = Changelog-With $current $Version $Notes (Get-Date).ToUniversalTime()
    $file = [IO.Path]::Combine([IO.Path]::GetTempPath(), "CHANGELOG-$Version.md")
    $index = [IO.Path]::Combine([IO.Path]::GetTempPath(), "release-index-$Version")
    Write-Text $file $text
    $blob = Git @('hash-object', '-w', '--', $file)
    $previousIndex = $env:GIT_INDEX_FILE
    try {
        $env:GIT_INDEX_FILE = $index
        Git @('read-tree', $base) | Out-Null
        Git @('update-index', '--add', '--cacheinfo', "100644,$blob,CHANGELOG.md") | Out-Null
        $tree = Git @('write-tree')
    } finally {
        $env:GIT_INDEX_FILE = $previousIndex
        Remove-Item -LiteralPath $index, $file -ErrorAction SilentlyContinue
    }
    $commit = Git @('commit-tree', $tree, '-p', $base, '-m', "docs: add $Version to the changelog")
    $branch = "release/changelog-$Version"
    Git @('push', '--quiet', $Remote, "${commit}:refs/heads/$branch") | Out-Null
    $body = "The notes of release $Version, added to CHANGELOG.md so they live in the repo too.`n`nOpened by scripts/release.ps1."
    $pull = Api-Send 'POST' "repos/$Repo/pulls" @{ title = "docs: add $Version to the changelog"; head = $branch; base = $Develop; body = $body }
    $me = Api @('user')
    Api-Send 'POST' "repos/$Repo/issues/$($pull.number)/labels" @{ labels = @('documentation') } | Out-Null
    Api-Send 'POST' "repos/$Repo/issues/$($pull.number)/assignees" @{ assignees = @($me.login) } | Out-Null
    Say "Changelog pull request: $($pull.html_url)"
    return [pscustomobject]@{ Number = $pull.number; Sha = $commit; Url = $pull.html_url }
}

# Waits for the changelog pull request's checks, then merges it with a merge commit.
function Merge-ChangelogPull($Pull) {
    Say "Waiting for the checks on #$($Pull.Number) ..."
    $result = Wait-Until "the checks on #$($Pull.Number)" $ChecksTimeoutMinutes {
        $runs = Api @("repos/$Repo/commits/$($Pull.Sha)/check-runs?per_page=100")
        $all = @($runs.check_runs)
        if ($all.Count -eq 0) { return $null }
        if (@($all | Where-Object { $_.status -ne 'completed' }).Count -gt 0) { return $null }
        $bad = @($all | Where-Object { @('success', 'neutral', 'skipped') -notcontains $_.conclusion })
        if ($bad.Count -gt 0) { return 'failed: ' + (($bad | ForEach-Object { $_.name }) -join ', ') }
        'passed'
    }
    if ($result -ne 'passed') { Fail "The checks on $($Pull.Url) $result. Fix them, then merge it by hand." }
    Api-Send 'PUT' "repos/$Repo/pulls/$($Pull.Number)/merge" @{ merge_method = 'merge' } | Out-Null
    Say "  Merged #$($Pull.Number)."
}

try {
    Say "Fetching $Remote ..."
    $refspecs = @($Target, $Develop) | Sort-Object -Unique | ForEach-Object { "+refs/heads/${_}:refs/remotes/$Remote/$_" }
    Git (@('fetch', '--quiet', '--tags', '--force', $Remote) + $refspecs) | Out-Null

    if ($Check) {
        $latest = Api @("repos/$Repo/releases/latest")
        $version = $latest.tag_name
        $sha = Git @('rev-list', '-n', '1', "refs/tags/$version")
        Watch-Deploy $version $sha
        Check-Site $version
        return
    }

    $sha = Git @('rev-parse', "refs/remotes/$Remote/$Target")
    $last = Find-LastTag $sha
    if ($null -eq $last) { Fail "No release tag (such as 0.9.0) is part of $Target's history." }
    $tagSha = Git @('rev-list', '-n', '1', "refs/tags/$($last.Text)")
    if ($tagSha -eq $sha) { Say "$Target is at $($last.Text). Nothing to release."; return }

    $merged = Find-MergedPulls "refs/tags/$($last.Text)..$sha"
    $problems = New-Object System.Collections.Generic.List[string]
    $pulls = New-Object System.Collections.Generic.List[object]
    foreach ($number in $merged.Numbers) {
        $pr = Api @("repos/$Repo/pulls/$number")
        if (-not (Has $pr 'merged_at')) { continue }
        if ((Has $pr.head 'ref') -and $pr.head.ref -like 'release/*') { continue }
        $labels = @($pr.labels | ForEach-Object { $_.name })
        $milestone = if (Has $pr 'milestone') { $pr.milestone.title } else { $null }
        $kind = Kind-Of $labels
        $body = if (Has $pr 'body') { [string]$pr.body } else { '' }
        $todo = $null
        $typed = @($labels | Where-Object { @('bugfix', 'bug', 'enhancement', 'documentation', 'dependencies') -contains $_ })
        if ($typed.Count -eq 0) {
            $problems.Add(("#{0} {1}: label it bugfix, enhancement, documentation or dependencies. {2}" -f $number, $pr.title, $pr.html_url))
        }
        if ($kind -eq 'breaking') {
            $todo = Breaking-Section $body
            if ($null -eq $todo) { $problems.Add(("#{0} is labelled breaking but its description has no 'Breaking' section saying what to do. {1}" -f $number, $pr.html_url)) }
        }
        $pulls.Add([pscustomobject]@{
            Number = $number; Title = $pr.title; Text = (Clean-Title $pr.title); Labels = $labels
            Kind = $kind; Milestone = $milestone; WhatToDo = $todo
        })
    }

    # The number the labels give.
    $part = 'patch'
    if (@($pulls | Where-Object { $_.Kind -eq 'breaking' }).Count -gt 0) { $part = 'major' }
    elseif (@($pulls | Where-Object { $_.Kind -eq 'new' }).Count -gt 0) { $part = 'minor' }
    $because = $part
    if ($last.Major -eq 0) {
        # Before 1.0.0: a breaking change bumps the minor, everything else the patch.
        $part = if ($part -eq 'major') { 'minor' } else { 'patch' }
        $because = "$because, before 1.0.0 a $part"
    }
    $next = Bump $last $part
    $reason = "labels ($because)"

    # A planned milestone may raise it to the next patch, minor or major, never lower it.
    $successors = @((Bump $last 'patch').Text, (Bump $last 'minor').Text, (Bump $last 'major').Text)
    $planned = @($pulls | Where-Object { $_.Milestone } | ForEach-Object { $_.Milestone } | Sort-Object -Unique)
    foreach ($title in $planned) {
        $milestoneVersion = Parse-Version $title
        if ($null -eq $milestoneVersion) { continue }
        if ($successors -notcontains $milestoneVersion.Text) {
            if ((Compare-Version $milestoneVersion $last) -gt 0) { Say "Note: milestone $title is not the next patch, minor or major after $($last.Text), so it does not set the number." }
            continue
        }
        if ((Compare-Version $milestoneVersion $next) -gt 0) {
            $next = $milestoneVersion
            $reason = "milestone $title (labels gave $((Bump $last $part).Text))"
        }
    }

    $existing = Git @('rev-parse', '-q', '--verify', "refs/tags/$($next.Text)") -Allow @(1)
    if ($existing) { $problems.Add("The tag $($next.Text) already exists.") }

    Say ''
    Say ("Last release: {0}   Target: {1} at {2}" -f $last.Text, $Target, $sha.Substring(0, 8))
    Say ("Next release: {0}   from {1}" -f $next.Text, $reason)
    Say ''
    Say 'Merged pull requests:'
    foreach ($pull in $pulls) {
        $kindText = if ($pull.Kind) { $Kinds[$pull.Kind] } else { 'NO LABEL' }
        $milestoneText = if ($pull.Milestone) { "  [$($pull.Milestone)]" } else { '' }
        Say ("  #{0,-5} {1,-16} {2}{3}" -f $pull.Number, $kindText, $pull.Title, $milestoneText)
    }
    if ($merged.Direct.Count -gt 0) {
        Say ''
        Say 'Commits that came in without a pull request (not counted):'
        foreach ($commit in $merged.Direct) { Say "  $commit" }
    }
    if ($pulls.Count -eq 0) { $problems.Add("No merged pull requests since $($last.Text).") }

    if ($NotesFile) {
        $notes = Read-Text $NotesFile
        Say ''
        Say "Notes from $NotesFile"
    } else {
        $notes = Notes-For $pulls
    }
    Say ''
    Say '----- release notes -----'
    Say $notes.TrimEnd()
    Say '-------------------------'

    if ($problems.Count -gt 0) {
        Say ''
        Say 'Not released:'
        foreach ($problem in $problems) { Say "  - $problem" }
        Say 'Fix the labels or descriptions on GitHub, then run this again.'
        exit 1
    }

    if ($Plan) {
        $draft = [IO.Path]::Combine([IO.Path]::GetTempPath(), "release-notes-$($next.Text).md")
        if (-not $NotesFile) { Write-Text $draft $notes; Say "Notes written to $draft. Edit them and pass -NotesFile to use them." }
        Say 'Plan only: nothing was published.'
        return
    }

    if (-not $Yes) {
        $answer = Read-Host "Publish $($next.Text) from $Target at $($sha.Substring(0, 8))? Type the version to go on"
        if ($answer.Trim() -ne $next.Text) { Say 'Stopped: nothing was published.'; exit 1 }
    }

    $release = Api-Send 'POST' "repos/$Repo/releases" @{
        tag_name = $next.Text; target_commitish = $sha; name = $next.Text; body = $notes
        draft = $false; prerelease = $false
    }
    Say "Published $($next.Text): $($release.html_url)"

    $changelog = $null
    if (-not $NoChangelog) { $changelog = Open-ChangelogPull $next.Text $notes }

    if ($NoWait) {
        Say 'Not waiting. Run with -Check later to watch the deploy and check the live site.'
        if ($changelog) { Say "Merge $($changelog.Url) once its checks pass." }
        return
    }

    Watch-Deploy $next.Text $sha
    Check-Site $next.Text
    if ($changelog) { Merge-ChangelogPull $changelog }
    Say ''
    Say "Released $($next.Text)."
} finally {
    [Console]::OutputEncoding = $previousOutputEncoding
}
