<?php
declare(strict_types=1);

/**
 * Utilitaires de génération de fichiers OpenDocument Text (.odt).
 */

function odtXmlEsc(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function odtP(string $text, string $style = 'Standard'): string
{
    return '<text:p text:style-name="' . $style . '">' . odtXmlEsc($text) . '</text:p>';
}

function odtH(string $text, int $level): string
{
    return '<text:h text:outline-level="' . $level . '" text:style-name="Heading_20_' . $level . '">'
        . odtXmlEsc($text) . '</text:h>';
}

/** @param list<string> $items */
function odtLi(array $items): string
{
    $rows = '';
    foreach ($items as $item) {
        $rows .= '<text:list-item>' . odtP($item) . '</text:list-item>';
    }

    return '<text:list text:style-name="L1">' . $rows . '</text:list>';
}

/** @param list<string> $headers @param list<list<string>> $rows */
function odtTable(array $headers, array $rows): string
{
    $head = '';
    foreach ($headers as $cell) {
        $head .= '<table:table-cell>' . odtP($cell) . '</table:table-cell>';
    }
    $body = '';
    foreach ($rows as $row) {
        $body .= '<table:table-row>';
        foreach ($row as $cell) {
            $body .= '<table:table-cell>' . odtP($cell) . '</table:table-cell>';
        }
        $body .= '</table:table-row>';
    }
    $n = count($headers);

    return '<table:table table:name="Table">'
        . '<table:table-column table:number-columns-repeated="' . $n . '"/>'
        . '<table:table-header-rows><table:table-row>' . $head . '</table:table-row></table:table-header-rows>'
        . $body
        . '</table:table>';
}

/** @param list<string> $parts */
function odtBuildContentXml(array $parts): string
{
    $contentBody = implode("\n", $parts);

    return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"
  xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"
  xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0"
  office:version="1.2">
  <office:body>
    <office:text>
{$contentBody}
    </office:text>
  </office:body>
</office:document-content>
XML;
}

function odtMetaXml(string $title, string $isoDate): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<office:document-meta xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:dc="http://purl.org/dc/elements/1.1/"
  xmlns:meta="urn:oasis:names:tc:opendocument:xmlns:meta:1.0">
  <office:meta>
    <dc:title>{$title}</dc:title>
    <dc:creator>Étiq — documentation</dc:creator>
    <dc:date>{$isoDate}</dc:date>
  </office:meta>
</office:document-meta>
XML;
}

const ODT_MANIFEST = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0">
  <manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.text"/>
  <manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/>
  <manifest:file-entry manifest:full-path="styles.xml" manifest:media-type="text/xml"/>
  <manifest:file-entry manifest:full-path="meta.xml" manifest:media-type="text/xml"/>
</manifest:manifest>
XML;

const ODT_STYLES = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<office:document-styles xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0"
  xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"
  xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0">
  <office:styles>
    <style:style style:name="Standard" style:family="paragraph"/>
    <style:style style:name="Heading_20_1" style:family="paragraph" style:parent-style-name="Standard">
      <style:text-properties fo:font-size="18pt" fo:font-weight="bold"/>
    </style:style>
    <style:style style:name="Heading_20_2" style:family="paragraph" style:parent-style-name="Standard">
      <style:text-properties fo:font-size="14pt" fo:font-weight="bold"/>
    </style:style>
    <style:style style:name="Heading_20_3" style:family="paragraph" style:parent-style-name="Standard">
      <style:text-properties fo:font-size="12pt" fo:font-weight="bold"/>
    </style:style>
  </office:styles>
</office:document-styles>
XML;

/** @param list<array{name: string, data: string, store?: bool}> $entries */
function odtBuildZipArchive(array $entries): string
{
    $out = '';
    $central = '';
    $offset = 0;

    foreach ($entries as $entry) {
        $name = $entry['name'];
        $data = $entry['data'];
        $store = !empty($entry['store']);
        $method = $store ? 0 : 8;
        $compressed = $store ? $data : gzdeflate($data);
        $crc = crc32($data);
        if ($crc < 0) {
            $crc += 0x100000000;
        }
        $size = strlen($data);
        $csize = strlen($compressed);

        $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, 0, 0, $crc, $csize, $size, strlen($name), 0);
        $out .= $name . $compressed;

        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $method, 0, 0, $crc, $csize, $size, strlen($name), 0, 0, 0, 0, 0, $offset);
        $central .= $name;

        $offset += 30 + strlen($name) + $csize;
    }

    $cdSize = strlen($central);
    $out .= $central;
    $out .= pack('VvvvvVVv', 0x06054b50, 0, 0, count($entries), count($entries), $cdSize, $offset, 0);

    return $out;
}

/** @param list<string> $parts */
function odtWriteFile(string $outputPath, string $title, array $parts): void
{
    $iso = date('Y-m-d');
    $content = odtBuildContentXml($parts);
    $meta = odtMetaXml(odtXmlEsc($title), $iso);
    $mimetype = 'application/vnd.oasis.opendocument.text';

    $zipBytes = odtBuildZipArchive([
        ['name' => 'mimetype', 'data' => $mimetype, 'store' => true],
        ['name' => 'META-INF/manifest.xml', 'data' => ODT_MANIFEST],
        ['name' => 'meta.xml', 'data' => $meta],
        ['name' => 'styles.xml', 'data' => ODT_STYLES],
        ['name' => 'content.xml', 'data' => $content],
    ]);

    if (file_put_contents($outputPath, $zipBytes) === false) {
        throw new RuntimeException("Impossible d'écrire {$outputPath}");
    }
}
