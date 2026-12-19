<?php

namespace App\Support;

/**
 * The kinds of files that can be attached, by extension. The type a file is served as comes from here and never from
 * what the upload claims to be, and a file is only shown in the browser when it is an image, a PDF or plain text.
 * Pages that run scripts (HTML, SVG) are not accepted at all.
 */
final class AttachmentTypes
{
    /** @var array<string, string> */
    private const IMAGES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'bmp' => 'image/bmp',
        'avif' => 'image/avif',
        'heic' => 'image/heic',
        'heif' => 'image/heif',
        'tif' => 'image/tiff',
        'tiff' => 'image/tiff',
    ];

    /** @var array<string, string> */
    private const TEXT = [
        'txt' => 'text/plain',
        'log' => 'text/plain',
        'md' => 'text/plain',
        'csv' => 'text/csv',
        'tsv' => 'text/tab-separated-values',
        'json' => 'application/json',
        'xml' => 'application/xml',
        'yaml' => 'application/yaml',
        'yml' => 'application/yaml',
    ];

    /** @var array<string, string> */
    private const DOCUMENTS = [
        'pdf' => 'application/pdf',
        'rtf' => 'application/rtf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /** @var array<string, string> LibreOffice (OpenDocument) and the OpenOffice files it opens. */
    private const LIBREOFFICE = [
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
        'odg' => 'application/vnd.oasis.opendocument.graphics',
        'odf' => 'application/vnd.oasis.opendocument.formula',
        'odb' => 'application/vnd.oasis.opendocument.database',
        'odc' => 'application/vnd.oasis.opendocument.chart',
        'odi' => 'application/vnd.oasis.opendocument.image',
        'odm' => 'application/vnd.oasis.opendocument.text-master',
        'ott' => 'application/vnd.oasis.opendocument.text-template',
        'ots' => 'application/vnd.oasis.opendocument.spreadsheet-template',
        'otp' => 'application/vnd.oasis.opendocument.presentation-template',
        'otg' => 'application/vnd.oasis.opendocument.graphics-template',
        'fodt' => 'application/vnd.oasis.opendocument.text-flat-xml',
        'fods' => 'application/vnd.oasis.opendocument.spreadsheet-flat-xml',
        'fodp' => 'application/vnd.oasis.opendocument.presentation-flat-xml',
        'fodg' => 'application/vnd.oasis.opendocument.graphics-flat-xml',
        'sxw' => 'application/vnd.sun.xml.writer',
        'sxc' => 'application/vnd.sun.xml.calc',
        'sxi' => 'application/vnd.sun.xml.impress',
        'sxd' => 'application/vnd.sun.xml.draw',
    ];

    /** @var array<string, string> The shortcut files Google Drive downloads for a Google document. */
    private const GOOGLE = [
        'gdoc' => 'application/vnd.google-apps.document',
        'gsheet' => 'application/vnd.google-apps.spreadsheet',
        'gslides' => 'application/vnd.google-apps.presentation',
        'gdraw' => 'application/vnd.google-apps.drawing',
        'gform' => 'application/vnd.google-apps.form',
    ];

    /** @var list<string> */
    private const VIEWABLE_IN_BROWSER = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp', 'image/avif', 'application/pdf', 'text/plain'];

    /** @return array<string, string> Extension => the type the file is served as. */
    public static function all(): array
    {
        return self::IMAGES + self::TEXT + self::DOCUMENTS + self::LIBREOFFICE + self::GOOGLE;
    }

    /** @return list<string> */
    public static function extensions(): array
    {
        return array_keys(self::all());
    }

    public static function isAllowed(string $extension): bool
    {
        return isset(self::all()[strtolower($extension)]);
    }

    public static function mimeType(string $extension): ?string
    {
        return self::all()[strtolower($extension)] ?? null;
    }

    public static function isImage(string $mimeType): bool
    {
        return str_starts_with($mimeType, 'image/');
    }

    public static function isViewableInBrowser(string $mimeType): bool
    {
        return in_array($mimeType, self::VIEWABLE_IN_BROWSER, true);
    }
}
