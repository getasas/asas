<?php

declare(strict_types=1);

namespace Kit\Brd;

use Kit\KitException;

/**
 * Turns a Word .docx file (a BRD, Arabic or English) into plain text an agent can read. Port of
 * tools/docx-to-text.ps1: headings become "#" lines, numbered or bulleted paragraphs become "- " lines, table rows
 * become "cell | cell" lines. The text itself is not changed: no translation, no reordering of right-to-left text.
 * Needs the PHP extensions zip and dom.
 */
final class DocxText
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const XML = 'http://www.w3.org/XML/1998/namespace';

    /** The text of the .docx file, lines ended with "\n", one "\n" at the end. */
    public function convert(string $path): string
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'docx') {
            throw new KitException('Only .docx is supported. Open the file in Word and save it as .docx');
        }
        if (! is_file($path)) {
            throw new KitException("File not found: $path");
        }

        return $this->fromXml($this->documentXml($path));
    }

    /** word/document.xml out of the zip. */
    private function documentXml(string $path): string
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new KitException('Reading a Word file needs the PHP extension "zip". Fix: enable extension=zip in php.ini, or save the BRD as PDF or Markdown.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new KitException('This is not a Word .docx file (it cannot be opened as a zip).');
        }
        try {
            $index = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_replace('\\', '/', (string) $zip->getNameIndex($i)) === 'word/document.xml') {
                    $index = $i;
                    break;
                }
            }
            if ($index === false) {
                throw new KitException('This is not a Word .docx file (word/document.xml is missing).');
            }
            $xml = $zip->getFromIndex($index);
            if ($xml === false) {
                throw new KitException('This is not a Word .docx file (word/document.xml cannot be read).');
            }

            return $xml;
        } finally {
            $zip->close();
        }
    }

    /** The text of one word/document.xml. */
    public function fromXml(string $xml): string
    {
        if (! class_exists(\DOMDocument::class)) {
            throw new KitException('Reading a Word file needs the PHP extension "dom". Fix: enable extension=dom (php-xml) in php.ini, or save the BRD as PDF or Markdown.');
        }
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new KitException('This Word file is refused: word/document.xml has a DOCTYPE, which a real Word file never has. Open it in Word and save it again as .docx.');
        }
        $doc = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        try {
            $loaded = $doc->loadXML($xml, LIBXML_NONET);
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($before);
        }
        if (! $loaded) {
            throw new KitException('This is not a Word .docx file (word/document.xml is not valid XML).');
        }
        $xp = new \DOMXPath($doc);
        $xp->registerNamespace('w', self::W);

        $body = $xp->query('/w:document/w:body')->item(0);
        if (! $body instanceof \DOMElement) {
            throw new KitException('This is not a Word .docx file (no document body).');
        }

        $lines = [];
        foreach ($body->childNodes as $node) {
            if (! $node instanceof \DOMElement || $node->namespaceURI !== self::W) {
                continue;
            }
            if ($node->localName === 'p') {
                $lines[] = $this->prefix($xp, $node).$this->paragraph($xp, $node);
            } elseif ($node->localName === 'tbl') {
                foreach ($xp->query('w:tr', $node) as $row) {
                    $cells = [];
                    foreach ($xp->query('w:tc', $row) as $cell) {
                        $parts = [];
                        foreach ($xp->query('w:p', $cell) as $p) {
                            $parts[] = $this->paragraph($xp, $p);
                        }
                        $cells[] = implode(' ', $parts);
                    }
                    $lines[] = implode(' | ', $cells);
                }
                $lines[] = '';
            }
        }

        $text = implode("\n", $lines);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return rtrim($text, "\n")."\n";
    }

    /** Text of one paragraph: text, tabs and line breaks of its runs, in order (tab stops in pPr are not runs). */
    private function paragraph(\DOMXPath $xp, \DOMNode $p): string
    {
        $out = '';
        foreach ($xp->query('.//w:r/w:t | .//w:r/w:tab | .//w:r/w:br', $p) as $n) {
            $out .= match ($n->localName) {
                't' => $this->runText($n),
                'tab' => "\t",
                'br' => "\n",
                default => '',
            };
        }

        return $out;
    }

    /**
     * The text of one w:t. A w:t that holds only white space counts only with xml:space="preserve" (on it or above
     * it): the .NET reader the PowerShell tool used drops the others, and Word always writes the attribute.
     */
    private function runText(\DOMNode $t): string
    {
        $text = $t->textContent;
        if ($text === '' || trim($text, " \t\r\n") !== '') {
            return $text;
        }
        for ($n = $t; $n instanceof \DOMElement; $n = $n->parentNode) {
            if ($n->hasAttributeNS(self::XML, 'space')) {
                return $n->getAttributeNS(self::XML, 'space') === 'preserve' ? $text : '';
            }
        }

        return '';
    }

    /** Prefix of a paragraph: "# " for a title, "#" x level for headings, "- " for list items. */
    private function prefix(\DOMXPath $xp, \DOMElement $p): string
    {
        $style = $xp->query('w:pPr/w:pStyle', $p)->item(0);
        if ($style instanceof \DOMElement) {
            $val = $style->getAttributeNS(self::W, 'val');
            if (strcasecmp($val, 'Title') === 0) {
                return '# ';
            }
            if (preg_match('/^(?:heading)?([1-6])$/i', $val, $m) === 1) {
                return str_repeat('#', (int) $m[1]).' ';
            }
        }
        if ($xp->query('w:pPr/w:numPr', $p)->length > 0) {
            return '- ';
        }

        return '';
    }
}
