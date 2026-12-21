<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Throwable;

class PrintAgentArtifacts
{
    public function __construct(private ScanPrintDocument $documents) {}

    /**
     * Re-render into a new Cairo PDF before the customer approves the preview.
     * This is defense in depth; production still requires sandbox and hardware acceptance.
     */
    public function regenerate(UploadedFile $source, string $output): UploadedFile
    {
        try {
            $before = $this->documents->inspectA4($source, true);
            $process = new Process([(string) config('print-agent.pdftocairo'), '-pdf', '-origpagesizes', $source->getPathname(), $output], null, ['LC_ALL' => 'C']);
            $process->setTimeout(20);
            $process->mustRun();
            $file = new UploadedFile($output, 'prepared.pdf', 'application/pdf', null, true);
            if ($file->getSize() > 10 * 1024 * 1024 || $this->documents->inspectA4($file, true) !== $before) {
                throw new \RuntimeException('Regenerated PDF does not match the page geometry.');
            }

            return $file;
        } catch (Throwable) {
            throw ValidationException::withMessages(['parts' => 'Unable to regenerate this PDF for printing. Try a smaller document or use the counter.']);
        }
    }
}
