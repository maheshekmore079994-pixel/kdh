<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Throwable;

class ScanPrintDocument
{
    public function a4PageCount(UploadedFile $file): int
    {
        return $this->inspectA4($file)['pages'];
    }

    /** @return array{pages:int,orientation:string} */
    public function inspectA4(UploadedFile $file, bool $uniform = false): array
    {
        $pages = $this->pageCount($file, 'application/pdf');

        try {
            $process = new Process([(string) config('scan-print.pdfinfo'), '-f', '1', '-l', (string) $pages, '-box', $file->getPathname()], null, ['LC_ALL' => 'C']);
            $process->setTimeout(8);
            $process->run();
            $output = $process->getOutput();
            preg_match_all('/^Page\s+\d+\s+size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts/m', $output, $sizes, PREG_SET_ORDER);

            if ($process->isSuccessful() && count($sizes) === $pages) {
                $orientation = null;
                foreach ($sizes as $size) {
                    $current = (float) $size[1] < (float) $size[2] ? 'portrait' : 'landscape';
                    if ($uniform && $orientation !== null && $orientation !== $current) {
                        throw new \RuntimeException('Mixed page orientations within one print part.');
                    }
                    $orientation ??= $current;
                    $short = min((float) $size[1], (float) $size[2]);
                    $long = max((float) $size[1], (float) $size[2]);

                    if (abs($short - 595.276) > 2 || abs($long - 841.89) > 2) {
                        throw new \RuntimeException('Non-A4 page.');
                    }
                }

                if ($uniform) {
                    preg_match_all('/^Page\\s+\\d+\\s+rot:\\s+0\\s*$/m', $output, $rotations);
                    preg_match_all('/^Page\\s+\\d+\\s+(?:MediaBox|CropBox):\\s+(-?[\\d.]+)\\s+(-?[\\d.]+)\\s+([\\d.]+)\\s+([\\d.]+)/m', $output, $boxes, PREG_SET_ORDER);
                    if (count($rotations[0]) !== $pages || count($boxes) !== 2 * $pages || $orientation === null) {
                        throw new \RuntimeException('Invalid A4 boxes or rotation.');
                    }
                    foreach ($boxes as $box) {
                        $width = $orientation === 'portrait' ? 595.276 : 841.89;
                        $height = $orientation === 'portrait' ? 841.89 : 595.276;
                        if (abs((float) $box[1]) > 2 || abs((float) $box[2]) > 2 || abs((float) $box[3] - $width) > 2 || abs((float) $box[4] - $height) > 2) {
                            throw new \RuntimeException('Invalid A4 box.');
                        }
                    }
                }

                return ['pages' => $pages, 'orientation' => $orientation ?? 'portrait'];
            }
        } catch (Throwable) {
            // Reject non-A4 or unreadable artifacts.
        }

        throw ValidationException::withMessages(['document' => 'The prepared PDF must contain only A4 pages. Prepare it again.']);
    }

    public function pageCount(UploadedFile $file, string $mime): int
    {
        if ($mime !== 'application/pdf') {
            $size = @getimagesize($file->getPathname());

            if ($size === false || $size['mime'] !== $mime || $size[0] * $size[1] > 20000000) {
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
