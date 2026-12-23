# Explicit export V0.3.4: contract and limits

Sole base: the complete V0.3.3 archive provided, SHA-256 `f7d41063458ed92333eaeb5a3b2fa66b96dd01ba96fc5bd190ab28ae9bc7a93f`.

## Four separate notions

- Admin language: the environment of the interface; neither the session state nor document.lang chooses a column.
- Configured locale of the Store View: obtained through WebsiteScope/Magento, with the active theme and its inheritance.
- Exported locale: that of the column, natural by default; any other one needs an advanced confirmation.
- Source Store View: explicitly identified for each column, including when four views share en_US.

The selector shows the Website, Store View name and code, locale and theme. The default is the current view when it is available; in advanced contexts without a single frontend view, the first choice offered stays visible and can be changed. The columns and their order persist between the steps. A change of the grid scope resets the wizard, the sources and the preparation caches. Late preparation responses are cancelled or ignored.

## Available sources

POST `workspaceExportSources`, existing export ACL and form_key, JSON field request:

```json
{"area":"frontend","website_id":1}
```

Usual response `{ok:true,data:{sources:[...],max_columns:12}}`. Each source contains website_id, website, store_view_id, store_code, store_name, locale, theme_id, theme, area. In frontend, the views of the available Websites are offered; the columns may come from different Websites. In the adminhtml area, when explicitly selected, an administrative context store_view_id=0 is offered for the requested Website: it is not the language of the admin session. The normal path remains frontend.

## Preview

POST `workspaceExportPreview`, export ACL, JSON request:

```json
{
  "token":"CURRENT_GRID_TOKEN",
  "origin":{"website_id":1,"store_id":2,"area":"frontend","controller_module":"","index_module":""},
  "columns":[
    {"locale":"fr_FR","store_view_id":2,"website_id":1},
    {"locale":"nl_NL","store_view_id":4,"website_id":1}
  ],
  "mode":"all",
  "format":"matrix",
  "spreadsheet_safe":true,
  "prepared_contexts":[]
}
```

1 to 12 columns. locale is a valid string; store_view_id is an explicit integer. website_id is optional in frontend (store IDs are globally unique) and checked when provided. Two identical pairs are refused; two identical locales from different Store Views are allowed. The themes and the configured locale are deduced again on the server; no theme proposed by the client is taken as authoritative.

origin must match the grid token for the Website, Store View, area, controller and module limit. A token from the previous selection is refused with a request to read the scope again, without arbitrarily choosing a new origin.

The column contexts are determined by store_id/locale/theme_id/area, plus the controller/module options. An exact context present in the current catalogue is reused. prepared_contexts only contains suggestions of private tokens, to avoid scanning again when columns are reordered or a new preview is made. Missing, expired, obsolete or foreign suggestions are discarded, never used as another source; the grid token itself is still strictly validated. The other suggestions must match the requested context exactly before they are reused.

If the context is missing, Reading/Catalog prepares it. With an indexed origin catalogue, an exact available index may be opened; otherwise a direct read, made explicit in the returned metadata, is used. No discover or SQL index is created automatically. The values are produced only by Catalog::value, never by a new priority logic.

Response: preview_token, columns (headers), source_columns (effective sources, exported locale, configured locale, forced, actual mode, preparation/reuse, generation), prepared_contexts, sample, count, missing and warnings. The frontend shows the effective sources in the preview.

## Formats and scopes

- matrix, several Store Views: `key,fr_FR@tm_fr_fr,nl_NL@tm_nl`, or `key,en_US@store_c,en_US@store_d`. All source headers are unambiguous; collisions are refused.
- matrix, a single Store View: classic locale headers are possible, for example `key,fr_FR,nl_NL` with an explicitly confirmed forced locale. This is a matrix format for reading.
- standard: exactly one source column, two key/value columns **without a header**, Magento CSV unchanged.
- enriched: exactly one source, existing enriched header and metadata kept.

Multistore matrix files are neither Magento dictionaries nor an automatic multistore import format. The existing import mapping always requires an explicit target. Headers containing @ are not a valid locale to be mapped blindly.

mode all: union of the keys of the exported sources, without adding an origin catalogue that is not exported. Sorting uses the first column record that contains each key. mode filtered: the exact set of the origin grid, with the filters and sorting shared with Catalog, all pages. mode selected: ticked keys checked against that grid, without active filters or pagination. The values of each column remain those of its source, even if a key is not defined there (empty cell, no invented translation).

## Forced locale

A locale different from the configuration requires in the column:

```json
{"locale":"nl_NL","store_view_id":2,"force_locale":true,"force_confirmed":true}
```

This requests the nl_NL dictionaries with the same Store View and its theme and inheritance, through the existing collector; the Store View configuration is not modified. The interface offers this option in the advanced details, with a confirmation specific to the column. A source that is naturally Dutch does not carry the "forced" label. The former advanced mechanism to prepare a locale for imports remains available in their mapping.

## Confirmation, generation and lifecycle

`workspaceExport` still receives preview_token and creates the existing export job. The final generation does not choose new sources and does not rebuild the columns: it writes the frozen rows of the preview. Before and after writing, the linked catalogues, contexts/generations and override fingerprints are checked. A detected change invalidates the file and requires a new preview. The fingerprints match the overrides actually used to build the rows.

The private preview contains catalog_token (anchor), catalog_tokens (all sources), bindings and metadata. SnapshotLifecycle V0.3.3 is extended only to follow this list, during the scan and the allocation. A live preview or an active job retains all its dependencies of the same administrator after nominal expiry; the limits of 256 MiB/64 MiB/500 files and the cleanup cron are unchanged.

The V0.3.3 contract without columns remains available for API compatibility; it keeps its validation and its locale/reference rules. The new wizard always uses columns. Old previews can still be read by the V0.3.4 worker; a V0.3.3 rollback must not run the new previews.

## Times and limits

Synchronous preparation, without a hidden discovery job. Limit of 12 columns, 24 cache suggestions, a soft overall budget of about 35 seconds and a browser interruption after 65 seconds. The existing collector keeps its limits per context; it cannot be preempted between two native instructions: the overall budget is not a real-time stop. An error asks to reduce the scope or the columns, or to prepare indexes deliberately. Contexts that are already valid are reused; a forced locale follows the existing mechanism, which may also collect the natural locale of the same Store View.

The catalogues and rows stay in memory; this work adds neither SQL pagination nor a performance guarantee on 12 large catalogues. Direct snapshots are frozen reads, not a simultaneous transaction between Websites; native CSV/DB changes after that read are not all detected by the existing signatures. No certification on a real Magento is inferred from the local tests.
