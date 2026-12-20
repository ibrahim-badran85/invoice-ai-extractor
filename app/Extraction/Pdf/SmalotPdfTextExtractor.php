<?php

namespace App\Extraction\Pdf;

use App\Extraction\Contracts\PdfTextExtractor;
use App\Extraction\Exceptions\InvalidDocument;
use Smalot\PdfParser\Parser;
use Throwable;

final class SmalotPdfTextExtractor implements PdfTextExtractor
{
    public function text(string $absolutePath): string
    {
        try {
            $document = (new Parser)->parseFile($absolutePath);
        } catch (Throwable $error) {
            throw new InvalidDocument('The file is not a readable PDF: '.$error->getMessage());
        }

        $text = $document->getText();

        // Keep the internal spacing: the rule-based parser relies on gaps and
        // tabs to tell table cells apart. Only normalise line endings, turn
        // non-breaking spaces into plain ones, and trim each line.
        $normalised = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);

        $lines = array_map('rtrim', explode("\n", $normalised));

        return trim(implode("\n", $lines));
    }
}
