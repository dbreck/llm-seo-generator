# Developer Notes

Internal notes for working on this plugin. Not user-facing documentation.

## Distribution

Local-only. Installed via symlink from a Local WP site's `wp-content/plugins/` into this repo folder. **Never deployed to production** — see reasoning in project memory.

## Version Bumps

Three places must be updated in lockstep:

1. `llm-seo-generator.php` header: `* Version: X.Y.Z`
2. `llm-seo-generator.php` constant: `define('LLM_SEO_VERSION', 'X.Y.Z');`
3. `readme.txt`: `Stable tag: X.Y.Z`

Follow up with a `CHANGELOG.md` entry, a `chore(release): vX.Y.Z` commit, an annotated `vX.Y.Z` tag, and `gh release create`.

> **Known issue:** `readme.txt` was NOT updated during the v1.2.0 release — it still says `1.1.0`. Fix in next commit.

## Provider System

- Registered in `includes/class-llm-provider-manager.php::init_providers()`.
- Each provider (Claude, OpenAI, Ollama) extends `LLM_SEO_Abstract_Provider` and lives in `includes/providers/`.
- Provider config is persisted in individual WP options named `llm_seo_{provider}_{field}` (e.g. `llm_seo_claude_api_key`). All such options must be added to `register_setting()` calls in `class-admin-settings.php::register_settings()` or they silently fail to save through `options.php`.
- Model lists are fetched live from the provider API (Claude/OpenAI) with a 12-hour transient cache keyed by `md5(api_key)`. Cache is auto-cleared when the API key option changes.
- Ollama provider uses a hardcoded model list (no models-endpoint call implemented).

## Bulk Generation Flow

1. User picks fields + mode in the admin UI (`class-admin-settings.php` render + `admin/js/media-generator.js`).
2. JS calls `llm_count_images_for_bulk` to get the ID list and per-field missing breakdown.
3. JS then batches the IDs (10 at a time) through `llm_bulk_generate_media`.
4. Per attachment in `handle_bulk_generate_media`:
   - In "missing" mode, `$fields_to_generate` is narrowed per-image to only the fields actually empty on that image (Title is always included if selected).
   - If `$fields_to_generate` is empty after narrowing, the LLM call is skipped entirely (zero tokens).
   - Otherwise the prompt is built with only those fields, the response is parsed leniently, and whatever the LLM returned is saved.

## Parser Behavior

`parse_media_response()` in `class-ajax-handlers.php`:

- Strips markdown code fences (` ```json ` ... ` ``` `) before parsing.
- Uses a custom brace-balanced JSON extractor (`extract_json_object`) instead of a regex — handles nested objects, escaped quotes, and `}` inside strings.
- **Never throws on missing fields** — returns whatever the LLM included. Only throws if no parseable JSON at all or zero requested fields present.
- Fields are `sanitize_text_field`-ed before return (which strips newlines).

## PDFs & Videos

Excluded from all bulk queries — `find_all_images` and `find_images_missing_fields` filter with `post_mime_type => 'image'`, which only matches `image/*` MIME types.

## Image Browser (v1.2.0)

Added a visual image browser to both the Single Image and Bulk Process tabs.

**Architecture:**
- AJAX endpoint: `llm_browse_missing_images` in `class-ajax-handlers.php` — returns paginated images filtered by missing metadata fields (alt_text, caption, description). Returns thumbnail URLs, filenames, and per-image missing-field arrays.
- JS module: `ImageBrowser` in `admin/js/media-generator.js` — maintains separate state for `single` and `bulk` browsers. Single mode feeds into `MediaGenerator.fetchAttachmentData()`. Bulk mode collects IDs and feeds into `BulkProcessor.attachmentIds`.
- HTML: browser sections in `class-admin-settings.php`, one per tab (`#single-image-browser`, `#bulk-image-browser`).
- CSS: `.llm-image-browser`, `.llm-browser-grid`, `.llm-browser-item` etc. in `admin/css/media-generator.css`.

**Key details:**
- 24 images per page, paginated server-side.
- Single tab: click = select (replaces media picker selection).
- Bulk tab: click = toggle multi-select. "Select All on Page" / "Deselect All" / "Use Selected for Bulk Processing" buttons.
- Orange badges (Alt / Cap / Desc) show which fields are missing per image.
- Selected items get a blue border + checkmark overlay via `::after` pseudo-element using dashicons.
- The `all_ids` array is returned alongside paginated results so bulk "Use Selected" can work across pages (user selects across pages, accumulating in `state.selectedIds`).

## Debugging

- Providers log to `error_log()` with the prefix `LLM SEO Generator:`. Check the WordPress debug log (`wp-content/debug.log` if `WP_DEBUG_LOG` is on).
- Bulk generation failures show in the `#bulk-failed-count` element in the admin UI during/after a run.
