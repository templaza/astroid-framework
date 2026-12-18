# Security Policy

The Astroid Framework team takes the security of Astroid and of the websites built with it seriously. Thank you for helping us keep the Joomla community safe by reporting vulnerabilities responsibly.

## Supported versions

Security fixes are released for the latest minor version of Astroid Framework. Please make sure you can reproduce the issue on the [latest release](https://github.com/templaza/astroid-framework/releases/latest) before reporting it.

| Version | Supported |
| ------- | --------- |
| 4.0.x   | ✅ Yes |
| 3.6.x   | ✅ Yes |
| < 3.6   | ❌ No, please upgrade |

Astroid Framework supports **Joomla 4.4, 5 and 6** on **PHP 8.2 to 8.4**. Issues that only affect unsupported Joomla or PHP versions may not be fixed.

## Reporting a vulnerability

**Please do not report security vulnerabilities through public GitHub issues, pull requests, discussions, Discord or the Facebook group.**

Report them privately using one of these channels:

1. **GitHub private vulnerability reporting (preferred):** open the [Security tab](https://github.com/templaza/astroid-framework/security) of this repository and click **Report a vulnerability**.
2. **Email:** send your report to **info@templaza.com** with the subject line `[Security] Astroid Framework`.

To help us triage and fix the issue quickly, please include as much of the following as you can:

- The affected Astroid version, Joomla version and PHP version
- The type of issue (for example XSS, SQL injection, CSRF, access control bypass, remote code execution)
- The affected file(s), element, widget or admin screen
- Step-by-step instructions to reproduce the issue
- A proof of concept or exploit code, if available
- The impact, including how an attacker could exploit the issue
- Any suggested fix or mitigation

## What to expect

- **Acknowledgement:** we aim to confirm receipt of your report within **3 business days**.
- **Assessment:** we will investigate, confirm whether the issue is valid and keep you informed of our progress.
- **Fix and release:** once a fix is ready, we publish a new release of Astroid Framework and describe the fix in the [release notes](https://github.com/templaza/astroid-framework/releases).
- **Disclosure:** we ask that you keep the details private until a fixed version is available. When appropriate, we publish a GitHub Security Advisory and request a CVE.
- **Credit:** with your permission, we will credit you in the advisory and release notes.

## Scope

This policy covers the code in this repository: the Astroid Framework library, its system and captcha plugins, its modules and its bundled assets.

The following are **out of scope** and should be reported to their own maintainers:

- Joomla core: see the [Joomla Security Strike Team](https://developer.joomla.org/security.html)
- Third-party Joomla extensions and templates built on Astroid (contact the template provider)
- Third-party libraries in `framework/library/vendor/`, unless the vulnerability is caused by how Astroid uses them
- Vulnerabilities that require an already-compromised Super User account or server access

## Keeping your site safe

- Always run the latest version of Astroid Framework, your template and Joomla.
- Update from **System → Update → Extensions** in your Joomla administrator as soon as a new release is available.
- Follow the [Joomla security checklist](https://docs.joomla.org/Security_Checklist).

Thank you for helping to keep Astroid Framework and its users safe.
