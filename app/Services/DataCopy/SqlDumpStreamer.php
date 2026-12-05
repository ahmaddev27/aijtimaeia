<?php

namespace App\Services\DataCopy;

use App\Services\Backup\MysqldumpCommand;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * `mysqldump | gzip` of the registry tables, handed to the caller chunk by chunk as it is produced: no temp file, and
 * memory stays flat because the process output is dropped after each chunk. The password travels in the process
 * environment (MYSQL_PWD), never on the command line.
 */
class SqlDumpStreamer
{
    /** The registry and its structure, parents before children so the file restores in order. */
    public const TABLES = ['governorates', 'sectors', 'regions', 'org_tasks', 'committees', 'lookup_aliases', 'persons', 'person_roles'];

    private const ERROR_TAIL = 500;

    public function __construct(private readonly MysqldumpCommand $dump) {}

    public function command(): string
    {
        return "bash -o pipefail -c '".$this->dump->script(tables: self::TABLES)." | gzip'";
    }

    /** @return array<string, string> */
    public function environment(): array
    {
        return $this->dump->environment();
    }

    /**
     * @param  callable(string): void  $emit  receives every chunk of the gzip stream
     *
     * @throws DataCopyFailedException the pipeline exited with an error (the stream is already partly sent)
     */
    public function stream(callable $emit): void
    {
        $process = Process::fromShellCommandline($this->command(), null, $this->environment(), null, (float) config('export.data_copy.timeout'));
        $process->start();
        $errors = '';

        try {
            foreach ($process as $type => $chunk) {
                $type === Process::OUT ? $emit($chunk) : $errors = substr($errors.$chunk, -self::ERROR_TAIL);
            }
        } catch (ProcessTimedOutException) {
            throw new DataCopyFailedException('mysqldump timed out after '.(int) config('export.data_copy.timeout').' seconds');
        }

        $process->isSuccessful() || throw new DataCopyFailedException('mysqldump failed (exit '.$process->getExitCode().'): '.trim($errors));
    }
}
