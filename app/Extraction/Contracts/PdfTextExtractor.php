<?php

namespace App\Extraction\Contracts;

interface PdfTextExtractor
{
    /**
     * The plain text of the document, or an empty string when the PDF has no
     * text layer (a scan, for example).
     */
    public function text(string $absolutePath): string;
}
