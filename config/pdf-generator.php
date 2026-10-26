<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default PDF Driver
    |--------------------------------------------------------------------------
    |
    | The driver used by the Pdf facade and by injected builders.
    | Supported: "dompdf", "snappy", "mpdf", "fpdf", or any custom driver.
    |
    */

    'default' => env('PDF_DRIVER', 'dompdf'),

    /*
    |--------------------------------------------------------------------------
    | Document Defaults
    |--------------------------------------------------------------------------
    |
    | Starting settings of every new document, shared by all drivers. A driver
    | may override any of them in its own "defaults" array.
    |
    | paper:        "A4", "Letter", "Legal", "A5", ... or [width, height] in mm
    | orientation:  "portrait" or "landscape"
    | margins:      mm; one number, a CSS-style list, or keyed top/right/bottom/left
    | page_numbers: false, true ("Page {page} of {pages}") or a format string
    | default_font: font for text without its own CSS. Use a generic family
    |               ("sans-serif", "serif", "monospace") to get the same look on
    |               every driver, or a specific font name.
    | default_font_size: size in points for text without its own CSS
    | font_dir:     directory with custom fonts (ignored until it exists)
    | metadata:     title, author, subject, keywords, creator
    |
    */

    'defaults' => [
        'paper' => 'A4',
        'orientation' => 'portrait',
        'margins' => 10,
        'page_numbers' => false,
        'default_font' => env('PDF_DEFAULT_FONT', 'sans-serif'),
        'default_font_size' => env('PDF_DEFAULT_FONT_SIZE', 12),
        'font_dir' => storage_path('app/pdf/fonts'),
        'metadata' => [
            'creator' => env('APP_NAME'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Render Log
    |--------------------------------------------------------------------------
    |
    | Records the time, memory and output size of every render, per driver.
    | Off by default; it can also be switched on at runtime with
    | Pdf::enableRenderLog() and read with Pdf::getRenderLog().
    |
    | enabled: record from the start of every request / command
    | channel: log channel each entry is written to; null for the application's
    |          default channel, false to keep entries in memory only
    | level:   log level of the written entries
    |
    */

    'log' => [
        'enabled' => env('PDF_LOG_ENABLED', false),
        'channel' => env('PDF_LOG_CHANNEL'),
        'level' => env('PDF_LOG_LEVEL', 'debug'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Drivers
    |--------------------------------------------------------------------------
    |
    | Library-specific settings. "options" is passed straight to the library;
    | per-document options can also be set with ->setOption().
    |
    */

    'drivers' => [

        'dompdf' => [
            // https://github.com/dompdf/dompdf/blob/master/src/Options.php
            'options' => [
                'is_html5_parser_enabled' => true,
                // Remote resources and embedded PHP let the HTML fetch URLs or run
                // code on the server. Only enable them for HTML you fully trust.
                'is_remote_enabled' => env('PDF_DOMPDF_REMOTE', false),
                'is_php_enabled' => false,
                // Local files (images, CSS, fonts) can only be read from these directories.
                // storage/app/public is listed because public/storage links to it.
                'chroot' => [public_path(), storage_path('app/public')],
                'is_font_subsetting_enabled' => true,
            ],
        ],

        'snappy' => [
            // Absolute path, or a command name looked up on PATH.
            'binary' => env('SNAPPY_PDF_BINARY', '/usr/local/bin/wkhtmltopdf'),
            'timeout' => 60,
            // Any wkhtmltopdf option, see `wkhtmltopdf --extended-help`.
            'options' => [
                'no-outline' => true,
                'images' => true,
                // Print CSS sizes (e.g. 12pt) at their real size, like the other drivers,
                // instead of letting WebKit rescale the page.
                'disable-smart-shrinking' => true,
            ],
        ],

        'mpdf' => [
            'temp_dir' => storage_path('app/pdf/temp'),
            // https://mpdf.github.io/reference/mpdf-variables/overview.html
            'options' => [],
        ],

        'fpdf' => [
            'options' => [
                // Used when the default font is a specific font FPDF does not have.
                // Core fonts: Courier, Helvetica (Arial), Times, Symbol, ZapfDingbats.
                'font' => 'Helvetica',
                // Line height in mm; null follows the font size (1.2 × size, like browsers).
                'line_height' => null,
                'compress' => true,
            ],
        ],

    ],
];
