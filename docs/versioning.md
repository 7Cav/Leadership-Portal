# Versioning

How the portal's release numbers are picked. Use this page whenever a release is cut or someone asks "what number is
this?".

## The scheme

The portal uses [Semantic Versioning](https://semver.org): `MAJOR.MINOR.PATCH`, tagged bare (`1.4.0`, no leading `v`).
The deploy workflow refuses any other tag.

| Part | Goes up when | Example |
| --- | --- | --- |
| MAJOR | A release breaks something people or the host already rely on | Saved roll call templates stop rendering until they are edited, an `.env` key is renamed or removed, a URL others link to moves |
| MINOR | A release adds something, however big, and breaks nothing | A new S-shop module, a new page, a new template code, a new setting with a safe default |
| PATCH | A release only fixes things | A wrong count, a page that errors, a sync that stops on bad data |

A bump resets the parts to its right: 1.4.2 then a feature is 1.5.0, then a breaking change is 2.0.0.

### Size is not the test

MAJOR is about compatibility, not size. A new S-shop is a large feature, but it breaks nothing, so it is a MINOR. The
minor number has no ceiling: 1.9.0 is followed by 1.10.0, and 1.37.0 is normal. Ten S-shops in a year means ten or more
minors, and the major stays at 1 as long as nothing breaks.

Breaking changes should be rare. Where one can be avoided (keep the old template code working next to the new one, keep
the old `.env` key as a fallback for a release), avoid it and ship a MINOR instead.

### Before 1.0.0

While the version starts with `0.`, a breaking change bumps the MINOR (0.8.x to 0.9.0) and everything else bumps the
PATCH. 1.0.0 is the regiment-wide go-live; from then on the table above applies as written.

### Considered and not used

CalVer (`2026.12.1`) says when a release was made but not what it changes. For a web app released weekly, whether a
release is safe to deploy without touching templates or `.env` matters more than its date, so SemVer is used.

## Labels decide the number

Every PR already carries `bugfix` or `enhancement` (and `documentation` for docs-only PRs). A PR that breaks something
also carries `breaking`, and its description says what breaks and what to do about it.

The next version follows from the PRs merged since the last tag:

1. Any PR labelled `breaking`: MAJOR (MINOR before 1.0.0).
2. Otherwise any `enhancement`: MINOR.
3. Otherwise (`bugfix`, `documentation`, `dependencies` only): PATCH.

Nobody picks the number by hand. If the PRs since the last tag don't match what you meant to release, fix the labels,
not the number.

## Milestones

Milestones are for planning, not numbering:

- A milestone exists only for a MINOR (or MAJOR) planned ahead, such as 0.9.0 or 1.0.0, holding the issues it is meant
  to close.
- Patches get no milestone. A fix merged to `develop` ships in whichever release comes next.
- An issue with no release target (out of scope for now) has no milestone.
- If a planned milestone's work lands but the labels say the release is a different number (for example a breaking PR
  slipped in), rename the milestone to the number the release gets.

## Cutting a release

Releases are cut from `develop` by publishing a GitHub release, which builds the image and deploys it (see
[operations.md](operations.md#deploy)). Don't use prereleases: they build but never deploy, and turning one into a
release later fires no deploy.

A release script does the counting so the number is never worked out by hand:

- Lists the PRs merged into `develop` since the last tag and their labels.
- Works out the next version with the rules above and prints it with the PRs it is based on.
- Refuses if a merged PR has none of `bugfix`, `enhancement`, `documentation` or `dependencies`, so an unlabelled PR
  can't make a feature look like a fix.
- Writes the release notes from the PR titles, grouped as Breaking changes, New and Fixed, with what to do for each
  breaking change.
- With `-Plan` it prints all of this and changes nothing. Without it, it publishes the release.

### A fix while `develop` has unreleased features

When live needs a fix but `develop` already holds features that are not ready to go out, branch from the last tag
(`hotfix/1.4.1` from `1.4.0`), merge the fix there, release `1.4.1` from that branch, then merge the branch back into
`develop`. When `develop` holds only fixes, release from `develop` as usual.
