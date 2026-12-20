<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Throwable;

class ScanPrintDocument
{
    public function pageCount(UploadedFile $file, string $mime): int
    {
        if ($mime !== 'application/pdf') {
            $size = @getimagesize($file->getPathname());

            if ($size === false || ($size['mime'] ?? '') !== $mime || $size[0] * $size[1] > 20000000) {
                throw ValidationException::withMessages(['document' => 'Invalid or oversized image.']);
            }

            return 1;
        }

        try {
            // No shell interpolation, bounded execution, and no network access requested.
            $process = new Process([(string) config('scan-print.pdfinfo'), $file->getPathname()], null, ['LC_ALL' => 'C']);
            $process->setTimeout(8);
            $process->run();
            $output = $process->getOutput();

            if ($process->isSuccessful() && preg_match('/^Encrypted:\s+no\b/m', $output)
                && preg_match('/^Pages:\s+(\d+)\s*$/m', $output, $matches)) {
                $pages = (int) $matches[1];

                if ($pages >= 1 && $pages <= 200) {
                    return $pages;
                }
            }
        } catch (Throwable) {
            // Fail closed rather than trusting a submitted page count.
        }

        throw ValidationException::withMessages(['document' => 'Unable to read this PDF (maximum 200 pages; unlocked PDFs only). Ask the operator if the issue persists.']);
    }
}
