<div align="center">

# Astroid Framework

### The powerful, developer-friendly template framework for Joomla 4, 5 & 6

Design pixel-perfect, lightning-fast Joomla websites with a visual drag & drop builder,
then fine-tune every detail with SCSS, custom code and child templates.
**Free, open source and built for designers, developers and agencies.**

[![Build Status](https://github.com/templaza/astroid-framework/actions/workflows/ci.yml/badge.svg?branch=v4)](https://github.com/templaza/astroid-framework/actions/workflows/ci.yml)
[![GitHub release](https://img.shields.io/github/release/templaza/astroid-framework.svg)](https://github.com/templaza/astroid-framework/releases)
[![Github All Releases](https://img.shields.io/github/downloads/templaza/astroid-framework/total.svg)](https://github.com/templaza/astroid-framework/releases)
[![License: GPL v3](https://img.shields.io/badge/License-GPL%20v3-blue.svg)](https://www.gnu.org/licenses/gpl-3.0)
[![Discord](https://img.shields.io/discord/1098077651496874005?label=discord)](https://discord.gg/2MwtsAX4Py)
[![Go Pro](https://img.shields.io/badge/extend-with%20Astroid%20Pro-orange)](https://astroidframe.work/pricing)

[**Website**](https://astroidframe.work/) ·
[**Documentation**](https://docs.astroidframe.work/) ·
[**Widgets**](https://astroidframe.work/widgets) ·
[**Changelog**](https://github.com/templaza/astroid-framework/releases) ·
[**Discord**](https://discord.gg/2MwtsAX4Py) ·
[**Astroid Pro**](https://astroidframe.work/pricing)

</div>

> **🚀 Astroid 4.0 is here.** A redesigned Template Options screen, undo & redo in the Layout Builder, settings search, important security fixes and a fully translatable admin.
> [**Download 4.0.0**](https://github.com/templaza/astroid-framework/releases/tag/v4.0.0) · [See what's new →](#whats-new-in-astroid-40)

---

## Why Astroid?

Building a modern Joomla site usually means choosing between speed of design and control over the code. Astroid gives you both.

- **Build visually, without limits.** Compose entire pages, article layouts and reusable sub-layouts with a drag & drop Layout Builder and 50+ ready-made widgets.
- **Stay in control of the code.** Bootstrap 5, Sass/SCSS, custom CSS/JS, child templates and Joomla layout overrides: everything a developer expects, nothing that gets in the way.
- **Turn data into design.** With Astroid Pro, **Dynamic Content** fills any widget with live articles, categories or users, so one design renders a whole list of content.
- **Ship fast, lightweight sites.** Only the features you enable are loaded, so your pages stay lean, responsive and accessible.
- **Future-proof by design.** Built for Joomla 4, 5 and 6 and compatible with PHP 8.2 to 8.5.
- **Backed by a real team.** Developed and maintained by [TemPlaza](https://www.templaza.com/), powering a large catalogue of commercial Joomla templates.

## What's new in Astroid 4.0

Astroid 4.0 is a major update of the admin experience. **Your templates, layouts and settings keep working as before**: what changes is how fast and comfortable it is to edit them.

### ⚡ A faster Template Options screen
- **Search every setting:** type in the sidebar search or press **Ctrl/Cmd + K** and jump straight to any option.
- **Clearer navigation:** the sidebar highlights where you are, and multi-group pages such as Layout and Article/Blog show their groups as tabs.
- **Never lose work:** an *Unsaved changes* badge, a warning before you leave the page, and **Ctrl/Cmd + S** to save. A failed save now tells you so.
- **Refined fields:** compact color swatches for light and dark mode, and a single value-and-unit control for font size, letter spacing and line height.
- **In-app dialogs and notifications** that name what will be removed, can be closed and are announced to screen readers.

### 🧱 A smarter Layout Builder
- **Undo & redo** up to 50 steps (**Ctrl/Cmd + Z**, **Ctrl + Y** / **Ctrl/Cmd + Shift + Z**).
- Sections shown as cards with their name and actions; row, column and element actions work with keyboard focus and touch.
- Elements show their real name instead of the internal type.

### 🔒 Security
Astroid 4.0.0 includes a large round of security fixes. **Sites on Astroid 3.6.x or 4.0.0-rc1 should update.**
- A stronger math captcha: each challenge can be answered only once.
- The free template installer only installs TemPlaza template packages, and needs the permission to manage extensions.
- Dynamic Content only uses the allowed sources, fields and conditions in its database queries.
- Output that users can set (Open Graph tags, article types, author profiles, badges, Form Builder mails) is escaped or checked, and media uploads go through the same checks as the Joomla Media Manager.
- The Form Builder limits how often one visitor can send a form, and catches simple spam bots with a hidden field.
- Only Super Users and groups with the **No Filtering** text filter can change the Custom Code of a menu item.
- Request values used to build layout, preset and media paths are validated, and the folders that store options and layouts are protected from direct web access.

See the [4.0.0 release notes](https://github.com/templaza/astroid-framework/releases/tag/v4.0.0) for details. To report a vulnerability, follow the [security policy](SECURITY.md).

### 🌐 Translations
- Every admin text is now a language string, with a complete **German** translation included.

### 🧩 For developers
- A widget's `<icon>` can now hold **inline SVG code** instead of an icon font class.

Read the full guide: [What's New in Astroid 4.0](https://docs.astroidframe.work/getting-started/whats-new-in-astroid-4).

## Key features

### 🎨 Visual building
- Drag & drop **Layout Builder** with sections, rows, columns and widgets
- **Article Layout Builder** to design single-article pages
- **Sub-layouts Builder** for reusable blocks
- Advanced **responsive controls** per device and **custom breakpoints**
- Parallax backgrounds and advanced animation transformations
- **Undo & redo** and searchable Template Options (new in 4.0)

### 🧭 Navigation & header
- Advanced **Mega Menu** and **Off-Canvas Menu**
- Flexible logo and header options, including **SVG logos**
- Social icons and social share

### ✍️ Design system
- Advanced **typography** controls and centralized **button styles**
- **Light & Dark color mode**, with automatic color transformation
- Font Awesome 7 icons
- Full **RTL** support

### 🛠 Developer toolkit
- Bootstrap 5 and **Sass-ready** styling with custom SCSS & CSS
- **Child-template** support for safe, upgrade-proof customisation
- Unlimited custom code (head, body, CSS, JavaScript)
- **Import / export** of template settings
- Widget icons as Font Awesome classes or **inline SVG**
- Hooks such as `onAstroidAfterInitialise` and `onBeforeAstroidRender` for system plugins
- Clean, refactored, namespaced PHP codebase (`Astroid\`)

### 🔒 Built-in essentials
- **Astroid Captcha** with Google reCAPTCHA and Cloudflare Turnstile
- **Form Builder** spam protection: submission limit per visitor and a hidden honeypot field
- Cookie consent support
- Hardened file-path handling, escaped output and protected storage folders
- Fully translatable admin interface (English and German included)
- Advanced blog options
- Only enable what you need, for the best possible performance

## Widgets

Astroid ships with a growing library of widgets for the Layout Builder. [Browse them all on the website →](https://astroidframe.work/widgets)

<details>
<summary><strong>Layout widgets</strong></summary>

Accordion · Articles · Banner · Button · Component · Divider · Form Builder · Grid · Heading · Icons · Image · Image Carousel · Image Group · List · Map · Message · Module Position · Navigation · Pie Progress · Progress · Raw HTML · Slideshow · SVG · Testimonials · Text · Toast · Video · Video Button · UK Grid · UK Image · UK Testimonials

</details>

<details>
<summary><strong>Article widgets</strong> (for the Article Layout Builder)</summary>

Article Type Icon · Author Info · Comments · Content · Events · Full Image · Full Text · Infoblock · Intro Text · Links · Page Heading · Pagination · Related Posts · Social Share · Tags · Text · Title · Table of Contents

</details>

## Astroid Pro

Need more? **[Astroid Pro](https://astroidframe.work/pricing)** extends the free framework with Dynamic Content, premium widgets, effects and priority support.

### 🔄 Dynamic Content

Design a widget once and let Astroid fill it with real content from your site. Dynamic Content turns any widget into a data-driven block: no custom code, no extra extension.

- **Three content sources:** Joomla **Articles**, **Categories** and **Users**.
- **Precise filtering:** filter by category, set the start and quantity, and choose the order and direction.
- **Conditions:** combine field conditions with **AND / OR**, for example *articles with more than 70 hits*.
- **Field mapping:** click the dynamic icon next to a heading, text, image or link field and pick the source field to show.
- **Repeat automatically:** the widget renders once per result, and repeatable items (subforms) expand into one item per result.
- **Works across widgets:** built into 20+ core widgets such as Heading, Text, Image, Button, Grid, Slideshow, Testimonials and Accordion, and easy to add to your own (see below).

Set it up in **Layout → edit a widget → Advanced → Dynamic Content Settings**. [Read the Dynamic Content guide →](https://docs.astroidframe.work/astroid-pro/dynamic-content)

<details>
<summary><strong>Make your own widget Dynamic Content ready</strong></summary>

Add `dynamic="true"` to the fields that can be mapped, then read them with `$params->get()` as usual. Astroid sets the mapped value into `$params` and renders your widget layout once per result row.

```xml
<field type="astroidtext" name="mw_heading" label="Heading" dynamic="true"/>
```

- Read repeatable items with `new Astroid\Helper\SubForm(...)` so dynamic items are expanded.
- Because the widget can render several times per page, avoid fixed HTML ids and one-off global scripts: scope by `$element->id` and classes.

</details>

### 💎 More in Pro

- **Pro widgets:** Art Slider · Article Listing · Circle Text · CodePen · Countdown · Flex Gallery · Horizontal Timeline · Hover Motion · Image Motion Cursor · Listing Pro · Pricing Table · Timeline · UK Gallery · UK Pricing Table · UK Slider
- **Pro features:** Animation Pro · Cursor Effects · Responsive blog layout columns · Premium support

[**Upgrade to Astroid Pro →**](https://astroidframe.work/pricing)

## Requirements

| | Supported |
| --- | --- |
| **Joomla** | 4.4, 5.x, 6.x |
| **PHP** | 8.2, 8.3, 8.4 or 8.5 (for PHP 8.5, use Joomla 5.4 or newer) |
| **Browsers** | Chrome 85+, Firefox 91+, Edge 85+, Safari 14+ |

## Getting started

> **Upgrading from Astroid 3?** Back up your site, then update from **System → Update → Extensions** or install [4.0.0](https://github.com/templaza/astroid-framework/releases/tag/v4.0.0) over it. Your templates need no changes.

### Install from the Joomla Extensions Directory (recommended)

1. In your Joomla administrator, go to **System → Install → Extensions → Install from Web**.
2. Search for **"astroid"** and select **Astroid Framework**.
3. Click **Install**, then click **Get Started**.
4. Install an Astroid-based template and set it as your default site template.
5. Open your site's front end and start customising in **Template Options**.

### Install manually

1. Download the latest `astroid-framework-x.y.z.zip` from the [Releases page](https://github.com/templaza/astroid-framework/releases).
2. In your Joomla administrator, go to **System → Install → Extensions** and upload the zip file.

👉 New to Astroid? Follow the step-by-step guides in the [official documentation](https://docs.astroidframe.work/).

## Community & support

- 📖 [Documentation](https://docs.astroidframe.work/): user and developer guides
- 💬 [Discord](https://discord.gg/2MwtsAX4Py): chat with the team and other developers
- 👥 [Facebook group](https://www.facebook.com/groups/astroid): share your work and get help
- 🗺 [Roadmap](https://github.com/orgs/templaza/projects/3/views/4?sortedBy%5Bdirection%5D=desc&sortedBy%5BcolumnId%5D=Milestone): see what's coming next
- 🐞 [Issues](https://github.com/templaza/astroid-framework/issues): report bugs and request features
- 🔒 [Security policy](SECURITY.md): report vulnerabilities privately, not in public issues

## Find an Astroid template

Get a head start with professionally designed templates built on Astroid:

- [TemPlaza](https://www.templaza.com/joomla-templates.html)
- [JoomlaPlates](https://www.joomlaplates.com/)

## Contributing

Contributions are welcome! Fork the repository, create a branch from `v4`, and open a pull request with a clear description of the change. Please make sure your code runs on Joomla 4.4, 5 and 6 and on PHP 8.2 to 8.5. Every pull request is automatically linted, analysed with PHPStan and installed on all supported Joomla versions.

## Support the project

If Astroid helps you build better websites, you can support its development:

- ☕ [Buy us a coffee](https://ko-fi.com/astroidframework)
- 🚀 [Upgrade to Astroid Pro](https://astroidframe.work/pricing)
- ⭐ Star this repository on GitHub

## License

Astroid Framework is free software released under the [GNU General Public License v3.0 or later](LICENSE).

<div align="center">

Made with ❤️ by [TemPlaza](https://www.templaza.com/)

</div>
