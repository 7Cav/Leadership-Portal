# Wiki templates for the portal's patches, guidons and order of battle

These are the wiki side of the portal's wiki feed (#888, see [operations.md](operations.md)). S6 creates each page on
the wiki once, with the text below. A company page then shows its patch, guidon and order of battle from the portal.

## Before the templates

1. In the wiki's `LocalSettings.php`, allow images from the portal: `$wgAllowExternalImagesFrom = [ '<portal address>/' ];`.
   A URL ending in `.png` then shows as the image itself. MediaWiki cannot resize an external image: a patch shows 200
   pixels high and a guidon 300 pixels wide.
2. For the order of battle table, install the External Data extension and allow it to read the portal's address
   (`$wgExternalDataSources` in current versions, `$edgAllowExternalDataFrom` in older ones). Without it, use the
   pasted table at the end of this page.
3. Set `WIKI_FEED_ENABLED=true` on the portal for the guidon and the order of battle. The patch address is always on.

## Template:Portal address

The portal's address, in one place. Replace the placeholder with it, no trailing slash.

```
<includeonly>https://PORTAL-ADDRESS</includeonly><noinclude>The Leadership Portal's address, used by the Portal templates.</noinclude>
```

## Template:Portal patch

`{{Portal patch|123}}` shows unit 123's patch, or the nearest one above it.

```
<includeonly>{{Portal address}}/patches/{{{1}}}.png</includeonly><noinclude>
Shows a unit's patch from the Leadership Portal. The number is the unit's, from its patch address on the portal.
Usage: <code><nowiki>{{Portal patch|123}}</nowiki></code></noinclude>
```

## Template:Portal guidon

`{{Portal guidon|123}}` shows unit 123's guidon, or the nearest one above it.

```
<includeonly>{{Portal address}}/guidons/{{{1}}}.png</includeonly><noinclude>
Shows a unit's guidon from the Leadership Portal. Usage: <code><nowiki>{{Portal guidon|123}}</nowiki></code></noinclude>
```

## Template:Portal ORBAT

`{{Portal ORBAT|123}}` shows company 123's order of battle (a platoon or section works too). Needs External Data.

```
<includeonly>{{#get_web_data:url={{Portal address}}/orbat/{{{1}}}.json
|format=JSON
|data=element=element,designation=designation,nickname=nickname,billet=billet,rank=rank,name=name,vacant=vacant
}}
{| class="wikitable portal-orbat"
! Element !! Callsign !! Billet !! Rank !! Name
{{#display_external_table:template=Portal ORBAT row
|data=element=element,designation=designation,nickname=nickname,billet=billet,rank=rank,name=name,vacant=vacant
}}
|}</includeonly><noinclude>
Shows a unit's order of battle from the Leadership Portal. Usage: <code><nowiki>{{Portal ORBAT|123}}</nowiki></code></noinclude>
```

## Template:Portal ORBAT row

One row of the table above.

```
<includeonly>
|-
| {{{element|}}} {{#if:{{{designation|}}}|({{{designation}}})}} || {{{nickname|}}} || {{{billet|}}} || {{#ifeq:{{{vacant|}}}|true|''Vacant''|{{{rank|}}}}} || {{{name|}}}</includeonly>
```

`#if` and `#ifeq` come with ParserFunctions, which most wikis have.

## Without External Data

Open `<portal address>/orbat/123.wiki` and paste the table it shows into the page. It does not update by itself: paste
it again after a change, or have a bot do it.
