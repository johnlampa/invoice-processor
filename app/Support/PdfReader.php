<?php

namespace App\Support;

use App\Exceptions\UnreadableInvoice;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/** Wraps the poppler command line tools. */
class PdfReader
{
    public function text(string $path): string
    {
        $result = Process::timeout(20)->run(['pdftotext', '-layout', '-enc', 'UTF-8', $path, '-']);

        $this->ensureReadable($result);

        return trim($result->output());
    }

    /** Poppler exits with 1 or 3 for a bad or locked file. Anything else is our problem, so let the job retry. */
    private function ensureReadable(ProcessResult $result): void
    {
        if (in_array($result->exitCode(), [1, 3], true)) {
            throw new UnreadableInvoice('The PDF is damaged or password protected.');
        }

        $result->throw();
    }

    /**
     * Render pages for a model to look at.
     *
     * @template T
     *
     * @param  callable(list<string>): T  $callback
     * @return T
     */
    public function withPageImages(string $path, int $maxPages, callable $callback): mixed
    {
        $directory = storage_path('app/pages-'.Str::uuid());
        File::ensureDirectoryExists($directory);

        try {
            $result = Process::timeout(60)->run([
                'pdftoppm', '-png', '-r', '130', '-l', (string) $maxPages, $path, $directory.'/page',
            ]);
            $this->ensureReadable($result);
            $pages = File::glob($directory.'/*.png');

            if ($pages === []) {
                throw new UnreadableInvoice('The PDF pages could not be rendered.');
            }

            return $callback(array_values($pages));
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
