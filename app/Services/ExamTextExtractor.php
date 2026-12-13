<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ExamTextExtractor
{
    public function extract(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'txt') {
            $text = file_get_contents($file->getRealPath());
        } elseif ($extension === 'docx') {
            $zip = new ZipArchive;
            if ($zip->open($file->getRealPath()) !== true || ($xml = $zip->getFromName('word/document.xml')) === false) {
                throw ValidationException::withMessages(['file' => 'The DOCX file could not be opened or does not contain document text.']);
            }
            $zip->close();
            $document = new \DOMDocument;
            $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $text = preg_replace('/\s+/', ' ', $document->textContent);
        } elseif ($extension === 'pdf') {
            $text = '[PDF supplied directly to Gemini for document reading.]';
        } else {
            throw ValidationException::withMessages(['file' => 'Upload a PDF, DOCX, or TXT examination.']);
        }

        if ($extension !== 'pdf' && trim((string) $text) === '') {
            throw ValidationException::withMessages(['file' => 'No readable text was found in the uploaded file.']);
        }

        return [
            'text' => (string) $text,
            'pdf' => $extension === 'pdf' ? ['contents' => file_get_contents($file->getRealPath())] : null,
            'extension' => $extension,
        ];
    }
}
