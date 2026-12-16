<?php

declare(strict_types=1);

namespace Kit\Brd;

use Kit\KitException;
use Kit\Process\Runner;
use Kit\Support\Ps;

/**
 * Turns a BRD (Word .docx, PDF, a Markdown or text file, or a folder of Markdown files; Arabic or English) into one
 * UTF-8 text. Port of tools/brd-to-text.ps1. The brd-to-plan skill reads only this text and quotes only from it;
 * QuoteChecker checks the plan's quotes against the same text.
 * - .docx: DocxText.
 * - .pdf: pdftotext -layout -enc UTF-8 (on the PATH, else the copy Git for Windows ships in mingw64\bin). Each page
 *   ends with a "--- page N ---" line, so a quote can cite the page.
 * - .md / .markdown / .txt: the file as it is. A folder: every .md file under it, by path, each after a
 *   "=== file: <relative path> ===" line.
 * Bidi control marks are removed and the text is normalised to NFC. The first line names the source and the
 * extractor. Refused when the result has almost no letters (a scanned PDF has no text layer; OCR is not supported).
 */
final class BrdText
{
    /** Fewer letters than this: a scan with no text layer. */
    public const MIN_LETTERS = 300;

    public const DOCX_EXTRACTOR = 'brd:text (docx)';

    /**
     * @param  list<string>|null  $pdfToText  the pdftotext command (program and leading arguments); null to look for it
     */
    public function __construct(
        private readonly Runner $runner = new Runner(),
        private readonly ?array $pdfToText = null,
    ) {
    }

    /**
     * @return array{text:string, extractor:string, source:string, lines:int, letters:int}
     *   text is the whole file to write (header line, empty line, the BRD text, one "\n" at the end)
     */
    public function convert(string $path): array
    {
        if (! file_exists($path)) {
            throw new KitException("Not found: $path");
        }
        $path = realpath($path) ?: $path;
        $name = basename($path);

        if (is_dir($path)) {
            [$text, $extractor] = $this->folder($path);
        } else {
            $rawExt = pathinfo($path, PATHINFO_EXTENSION);
            $ext = strtolower($rawExt);
            switch ($ext) {
                case 'docx':
                    $text = (new DocxText())->convert($path);
                    $extractor = self::DOCX_EXTRACTOR;
                    break;
                case 'pdf':
                    [$text, $extractor] = $this->pdf($path);
                    break;
                case 'md':
                case 'markdown':
                case 'txt':
                    $text = Utf8::read($path);
                    $extractor = 'plain text';
                    break;
                default:
                    throw new KitException("Unsupported file type '".($rawExt === '' ? '' : '.'.$rawExt)."'. Use .docx, .pdf, .md or a folder of .md files (save .doc as .docx).");
            }
        }

        // Bidi control marks (LRM, RLM, embeddings, overrides, isolates) carry no letters and break searching.
        $text = (string) preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', Utf8::clean($text));
        $text = str_replace("\r\n", "\n", self::nfc($text));
        $letters = (int) preg_match_all('/\p{L}/u', $text);
        if ($letters < self::MIN_LETTERS) {
            throw new KitException("Only $letters letters came out of $name: it is probably a scanned document with no text layer. OCR is not supported: ask the client for the Word file or a PDF with text.");
        }

        return [
            'text' => "[brd-to-text] source: $name | extractor: $extractor\n\n".Utf8::trimEnd($text)."\n",
            'extractor' => $extractor,
            'source' => $name,
            'lines' => substr_count($text, "\n") + 1,
            'letters' => $letters,
        ];
    }

    /** @return array{0:string, 1:string} text and extractor of a folder of Markdown files */
    private function folder(string $root): array
    {
        $root = rtrim($root, '/\\');
        $files = [];
        try {
            $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($walk as $file) {
                if ($file->isFile() && in_array(strtolower($file->getExtension()), ['md', 'markdown'], true)) {
                    $full = $file->getPathname();
                    $files[str_replace('\\', '/', ltrim(substr($full, strlen($root)), '/\\'))] = $full;
                }
            }
        } catch (\UnexpectedValueException $e) {
            throw new KitException("Cannot read the folder $root: ".$e->getMessage());
        }
        if ($files === []) {
            throw new KitException("No Markdown files under $root");
        }
        $parts = [];
        foreach (Ps::sort(array_keys($files)) as $rel) {
            $parts[] = "=== file: $rel ===\n".Utf8::read($files[$rel]);
        }

        return [implode("\n\n", $parts), 'markdown folder ('.count($files).' files)'];
    }

    /** @return array{0:string, 1:string} text with page markers, and the pdftotext version line */
    private function pdf(string $path): array
    {
        $exe = $this->pdfToText ?? $this->findPdfToText();
        if ($exe === null) {
            throw new KitException(DIRECTORY_SEPARATOR === '\\'
                ? 'pdftotext was not found. Install Git for Windows (it ships pdftotext in mingw64\bin) or put pdftotext (xpdf or poppler) on the PATH.'
                : 'pdftotext was not found. Install poppler (poppler-utils) or xpdf so that pdftotext is on the PATH.');
        }
        [, $versionLines] = $this->runner->capture([...$exe, '-v']);
        $version = trim((string) ($versionLines[0] ?? ''));

        $tmp = tempnam(sys_get_temp_dir(), 'kit-brd-');
        if ($tmp === false) {
            throw new KitException('Could not make a temporary file for pdftotext.');
        }
        try {
            $code = $this->runner->run([...$exe, '-layout', '-enc', 'UTF-8', $path, $tmp]);
            if ($code !== 0) {
                throw new KitException("pdftotext failed on $path (exit $code)");
            }
            $raw = Utf8::read($tmp);
        } finally {
            @unlink($tmp);
        }

        $pages = explode("\f", $raw);
        if (count($pages) > 1 && Ps::blank($pages[count($pages) - 1])) {
            array_pop($pages);
        }
        $text = '';
        foreach ($pages as $i => $page) {
            $text .= Utf8::trimEnd($page)."\n--- page ".($i + 1)." ---\n";
        }

        return [$text, $version];
    }

    /** @return list<string>|null pdftotext on the PATH, else the copy inside Git for Windows */
    private function findPdfToText(): ?array
    {
        $found = $this->runner->find('pdftotext');
        if ($found !== null) {
            return [$found];
        }
        if (DIRECTORY_SEPARATOR !== '\\') {
            return null;
        }
        $candidates = [];
        $git = $this->runner->findGit();
        if ($git !== null) {
            $candidates[] = dirname($git, 2).'\mingw64\bin\pdftotext.exe';
        }
        $local = getenv('LOCALAPPDATA');
        foreach ([getenv('ProgramFiles'), getenv('ProgramFiles(x86)'), $local ? $local.'\Programs' : false] as $pf) {
            if ($pf) {
                $candidates[] = $pf.'\Git\mingw64\bin\pdftotext.exe';
            }
        }
        foreach ($candidates as $c) {
            if (is_file($c)) {
                return [$c];
            }
        }

        return null;
    }

    /** Unicode NFC (the intl extension, or the polyfill the engine ships). */
    public static function nfc(string $s): string
    {
        $n = \Normalizer::normalize($s, \Normalizer::FORM_C);

        return $n === false ? $s : $n;
    }
}
