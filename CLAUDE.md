# Astroid Framework – notes for Claude

Astroid is a Joomla template framework by TemPlaza (https://astroidframe.work).
It ships as one Joomla **package** (`pkg_astroid.xml`) that holds the library (`astroid.xml`),
the `com_astroid` component, a system plugin, a captcha plugin and three admin/site modules. It must keep working on
**Joomla 5 and 6** and **PHP 8.2 – 8.4** (this branch, v5, no longer supports Joomla 4).

## Repository layout

| Path | What it is |
| --- | --- |
| `pkg_astroid.xml`, `pkg_script.php` | Package manifest and its install script. It lists one zip per extension. |
| `astroid.xml` | Library manifest. `<version>` is the release version. |
| `script.php` | Install/upgrade script of the library. |
| `components/com_astroid/` | The Astroid component (`admin/` with services, src, tmpl, sql, language). Its tables hold layouts. |
| `framework/library/astroid/Layout/` | Layout storage: `Repository::get()` returns the database-then-files chain when `com_astroid` is enabled, files only otherwise. `Draft` holds the working copy of a layout that is being edited and its check-out lock (`#__astroid_drafts`). |
| `framework/library/astroid/Builder/` | Front-end builder, server side: `Target` (the layout being edited, including the layout inside a template style), `Editor` (open, draft, save, close), `Token` and `Mode` (the site renders the draft for the editor's preview frame and marks the elements with `data-astroid-*`). The endpoints are `task=builder.*` in `com_astroid`; `js/builder-canvas.js` runs inside the preview frame. |
| `framework/library/astroid/` | Core PHP library, PSR-4 namespace `Astroid\` (Admin, Document, Template, Element, Helper…). |
| `framework/library/vendor/` | Composer dependencies, committed. **Never edit.** |
| `framework/elements/<name>/` | Layout-builder elements: an XML form + PHP layout per element. |
| `framework/options/`, `framework/forms/`, `framework/fields/` | Template option forms and custom fields. |
| `framework/frontend/`, `framework/layouts/`, `framework/html/` | Site-side rendering and layout overrides. |
| `plugins/astroid`, `plugins/astroidcaptcha` | System plugin and captcha plugin. |
| `modules/mod_astroid_*` | Menu, layout and clear-cache modules. |
| `assets/`, `css/`, `js/`, `joomla.asset.json` | Media, installed to `media/astroid/`. |
| `assets/vendor/{astroidmenuoptions,freetemplates,selectsublayout}` | Small Vite apps; their built `dist/` is committed. |
| `assets/vendor/manager/dist` | Built admin manager app. The source is not in this repo: **do not edit these bundles by hand.** |
| `assets/vendor/builder/dist` | Built front-end builder app, shown by `view=builder` of `com_astroid`. The source is in `templaza/astroid-vuejs` (`npm run build:builder`): **do not edit these bundles by hand.** `dist` is git-ignored, so new files there need `git add -f`. |
| `language/en-GB`, `language/de-DE` | Language files. |
| `build/` | `package.sh` (builds the zip), `download-joomla.sh`, PHPStan config. |

## Coding rules

- Follow the existing style of the file you touch; keep diffs small and focused on the request.
- Code must run on PHP 8.2 and on Joomla 5 and 6. Use `Joomla\CMS\...` namespaced classes, not the legacy `J*` aliases. Guard any API that only exists in a newer Joomla version.
- Every PHP file starts with the usual copyright docblock and `defined('_JEXEC') or die;` (or `\defined(...)`) like its neighbours.
- Escape output in layouts (`htmlspecialchars` / `$this->escape`), and use Joomla's input filtering and query binding for anything from the request or database.
- New user-facing strings go into **both** `language/en-GB/en-GB.astroid.ini` and `language/de-DE/de-DE.astroid.ini` (English text in de-DE is fine if no translation is given).
- If a `.js` file has a `.min.js` twin in `js/`, update both.
- If you add an element, field or file that must ship, check it is covered by `astroid.xml`, `pkg_astroid.xml` (new extensions) / `build/package.sh`.
- Do not bump `<version>` in `astroid.xml` or edit `.github/workflows/` unless explicitly asked.
- Never commit secrets, `node_modules`, or files under `framework/library/vendor/`.

## Checks before you push

CI (`.github/workflows/ci.yml`) runs PHP lint on 8.2–8.4, PHPStan level 0,
builds the package and installs it on Joomla 5 and 6. Locally you can at least run:

```bash
php -l path/to/changed-file.php
xmllint --noout astroid.xml plugins/*/*.xml modules/*/*.xml   # if you touched XML
```

## Pull requests

- One topic per PR. Title in English, imperative ("Fix …", "Add …").
- In the description: what changed, why, how it was checked, and `Fixes #<issue>` when it closes an issue.
- Mention anything you could not verify (e.g. visual changes you could not see in a browser).
