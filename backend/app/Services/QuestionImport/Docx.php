<?php

namespace App\Services\QuestionImport;

use App\Support\ZipFile;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Just enough of the Word (.docx) format to read and write plain
 * paragraphs - no extra PHP extension or library needed.
 *
 * A .docx is a zip archive; the text lives in word/document.xml. Reading
 * pulls that one file out of the archive (ZipFile) and returns its
 * paragraphs in order, noting which ones use Word's automatic numbering
 * (1. 2. 3. / A. B. C. that the user didn't type themselves). Writing builds
 * a minimal document, for the downloadable sample and for tests.
 */
class Docx
{
    private const WORD_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** Refuse documents whose text would unpack to more than this (zip bombs). */
    private const MAX_XML_BYTES = 20 * 1024 * 1024;

    /**
     * @return list<array{text: string, list: array{id: string, level: int}|null}>
     */
    public static function paragraphs(string $path): array
    {
        $xml = self::extract($path, 'word/document.xml');

        $dom = new DOMDocument;
        // LIBXML_NONET: never fetch anything from the network while parsing.
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('This file could not be read as a Word document.');
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::WORD_NS);

        $paragraphs = [];
        foreach ($xpath->query('//w:body//w:p') as $p) {
            /** @var DOMElement $p */
            $text = '';
            foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $p) as $node) {
                $text .= $node->localName === 't' ? $node->textContent : ' ';
            }

            $numId = $xpath->query('./w:pPr/w:numPr/w:numId/@w:val', $p)->item(0)?->nodeValue;
            $level = $xpath->query('./w:pPr/w:numPr/w:ilvl/@w:val', $p)->item(0)?->nodeValue;

            $paragraphs[] = [
                'text' => trim(preg_replace('/\s+/u', ' ', $text)),
                // numId "0" means numbering was switched off for this paragraph.
                'list' => $numId !== null && $numId !== '0' ? ['id' => $numId, 'level' => (int) $level] : null,
            ];
        }

        return $paragraphs;
    }

    /**
     * Build a .docx from paragraphs. A paragraph is a string, or an array:
     *   'text'        the words
     *   'list'        ['id' => '1', 'level' => 0] for Word's automatic
     *                 numbering (list 1 is "1. 2. 3.", list 2 is "A. B. C.")
     *   'bold'        true for bold
     *   'size'        font size in points (default 11)
     *   'indent'      true to indent (e.g. options under a question)
     *   'page_break'  true to start this paragraph on a new page
     *   'space_after' points of space after the paragraph
     *
     * @param list<string|array<string, mixed>> $paragraphs
     */
    public static function build(array $paragraphs): string
    {
        $body = '';
        foreach ($paragraphs as $paragraph) {
            $p = is_array($paragraph) ? $paragraph : ['text' => $paragraph];

            $pPr = '';
            if (! empty($p['page_break'])) {
                $pPr .= '<w:pageBreakBefore/>';
            }
            if (! empty($p['list'])) {
                $pPr .= '<w:numPr><w:ilvl w:val="' . (int) $p['list']['level'] . '"/><w:numId w:val="' . htmlspecialchars($p['list']['id'], ENT_XML1) . '"/></w:numPr>';
            }
            if (isset($p['space_after'])) {
                $pPr .= '<w:spacing w:after="' . ((int) $p['space_after'] * 20) . '"/>';
            }
            if (! empty($p['indent'])) {
                $pPr .= '<w:ind w:left="567"/>';
            }

            $rPr = '';
            if (! empty($p['bold'])) {
                $rPr .= '<w:b/>';
            }
            if (isset($p['size'])) {
                $rPr .= '<w:sz w:val="' . ((int) $p['size'] * 2) . '"/>';
            }

            $body .= '<w:p>' . ($pPr ? '<w:pPr>' . $pPr . '</w:pPr>' : '')
                . '<w:r>' . ($rPr ? '<w:rPr>' . $rPr . '</w:rPr>' : '')
                . '<w:t xml:space="preserve">' . htmlspecialchars((string) $p['text'], ENT_XML1) . '</w:t></w:r></w:p>';
        }

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                . '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
                . '</Relationships>',
            'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/numbering" Target="numbering.xml"/>'
                . '</Relationships>',
            'word/numbering.xml' => self::numberingXml(),
            'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<w:document xmlns:w="' . self::WORD_NS . '"><w:body>' . $body . '</w:body></w:document>',
        ];

        return self::zip($files);
    }

    /**
     * List 1: "1." numbering. List 2: "A." lettering at every level.
     */
    private static function numberingXml(): string
    {
        $abstract = fn (int $id, string $format, string $text) => '<w:abstractNum w:abstractNumId="' . $id . '">'
            . '<w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="' . $format . '"/><w:lvlText w:val="' . $text . '"/></w:lvl>'
            . '<w:lvl w:ilvl="1"><w:start w:val="1"/><w:numFmt w:val="upperLetter"/><w:lvlText w:val="%2."/></w:lvl>'
            . '</w:abstractNum>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:numbering xmlns:w="' . self::WORD_NS . '">'
            . $abstract(0, 'decimal', '%1.') . $abstract(1, 'upperLetter', '%1.')
            . '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num>'
            . '<w:num w:numId="2"><w:abstractNumId w:val="1"/></w:num>'
            . '</w:numbering>';
    }

    /**
     * Pull one file out of the archive.
     */
    private static function extract(string $path, string $wanted): string
    {
        $notWord = 'This file is not a Word (.docx) document. Save it as .docx and try again.';

        try {
            $files = ZipFile::read($path, fn (string $name) => $name === $wanted, self::MAX_XML_BYTES);
        } catch (RuntimeException $e) {
            throw new RuntimeException(match ($e->getCode()) {
                ZipFile::TOO_LARGE => 'This document is too large to read.',
                ZipFile::CORRUPT => 'This Word document could not be unpacked. Save it again as .docx and retry.',
                default => @filesize($path) >= 22 ? $notWord : 'This file could not be read as a Word document.',
            });
        }

        return $files[$wanted] ?? throw new RuntimeException($notWord);
    }

    private static function zip(array $files): string
    {
        return ZipFile::build($files);
    }
}
