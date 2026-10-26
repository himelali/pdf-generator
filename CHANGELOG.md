# Changelog

All notable changes to this package are documented in this file.

## 2.0.0 - Released

Rewrite around a driver-independent document model. See "Upgrading from 1.x" in the README.

### Added
- Laravel 10, 11, 12 and 13 support; PHP 8.2+.
- One generic builder API for DomPDF, Snappy (wkhtmltopdf), mPDF and FPDF.
- Immutable domain model: `Document`, `PageSize`, `Orientation`, `Margins`, `PageNumbering`, `Metadata`.
- Named and custom paper sizes rendered identically by every driver.
- `setPaper()`, `landscape()`, `portrait()`, CSS-style `setMargins()`, `loadFile()`, `setDefaultFont()`,
  metadata setters, custom page number formats, `setOption()` / `setOptions()`.
- `output()`, `save()` to a path or filesystem disk; `download()` / `stream()` return Laravel responses.
- Shared document `defaults` in config with per-driver overrides.
- Contracts for dependency injection: `PdfFactoryInterface`, `PdfBuilderInterface`, `PdfRendererInterface`.
- `Pdf::extend()` with renderer classes or closures; built-in drivers can be replaced.
- `Pdf::fake()` with `assertRendered()`, `assertRenderedCount()` and `assertNothingRendered()`.
- `PdfException` marker interface and `InvalidDocumentException`.
- Package auto-discovery; macroable builder.
- Shared `default_font` and `default_font_size` (config `defaults`, `setDefaultFont()`, `setDefaultFontSize()`) giving
  unstyled text the same font size on every driver; generic families (`sans-serif`, `serif`, `monospace`) map to
  each library's best font. Defaults: `sans-serif`, 12 pt.
- Render log: `Pdf::enableRenderLog()`, `disableRenderLog()`, `isRenderLogEnabled()`,
  `getRenderLog($driver)`, `getRenderSummary()` and `flushRenderLog()`, recording time, memory and size per driver and
  writing them to a log channel. The summary uses readable units (`ms`/`s`, `B`/`KB`/`MB`). Off by default (`log.enabled`, `log.channel`, `log.level`).
- `PdfManager::VERSION`, `Pdf::VERSION` and `Pdf::version()` (also on `PdfFactoryInterface`); the package is
  listed in `php artisan about`.

### Changed
- Renderers are built once and reused; every document still starts from a fresh builder.
- DomPDF `is_php_enabled` and `is_remote_enabled` default to `false`; `chroot` defaults to
  `public_path()` and `storage_path('app/public')` so local assets load.
- FPDF loads custom fonts from the font directory while keeping the core fonts, and falls back to its
  configured font when the shared default font is not available to FPDF.
- Snappy uses wkhtmltopdf's native page sizes where they match exactly.
- Download filenames: control characters are removed and an ASCII fallback (`document.pdf` when
  nothing can be transliterated) is always sent.
- Minimum versions: `dompdf/dompdf` 3.1.1 and `setasign/fpdf` 1.8.6; `dompdf/php-font-lib` and
  `dompdf/php-svg-lib` below 1.0.2 conflict, so no dependency raises PHP 8.4/8.5 deprecations.
- The Snappy binary is checked when the driver is first used instead of at boot.
- Config publish tag is `pdf-generator-config`.

### Removed
- `PdfDriverInterface` and the `Drivers\*` classes (replaced by builder + renderers).
- `setPageSize()` and `setFonts()` (use `setPaper()` and `setFontDirectory()`).
- FPDF `unit` option (all sizes are in millimetres).
- Required `h4cc/wkhtmltopdf-amd64` and `h4cc/wkhtmltoimage-amd64` (now suggested).
