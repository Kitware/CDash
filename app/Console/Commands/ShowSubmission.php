<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\SubmissionStatus;
use App\Models\Submission;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

class ShowSubmission extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'submission:show
                            {id : The submission\'s ID, as listed by submission:list}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Show everything about a submitted file';

    private const LABEL_WIDTH = 17;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $id = (string) $this->argument('id');
        if (!Str::isUuid($id)) {
            $this->error(OutputFormatter::escape($id) . ' is not a valid submission ID');
            return self::FAILURE;
        }

        $submission = Submission::with(['project', 'build.site', 'build.subProject'])->find($id);
        if ($submission === null) {
            $this->error("Submission {$id} does not exist");
            return self::FAILURE;
        }

        $this->field('ID', $submission->id);
        $this->field('Project', "{$submission->project?->name} ({$submission->projectid})");
        $this->showBuild($submission);
        $this->field('File type', $submission->type);
        $this->field('Client filename', $submission->filename ?? '—');
        $this->field('Status', self::describeStatus($submission));
        $this->showTimes($submission);
        $this->field('File', self::describeFile($submission->path));
        $this->showError($submission->error);

        return self::SUCCESS;
    }

    /**
     * Print a labelled value, with any further values, and any line breaks within them, as lines indented under it.  A
     * blank value is shown as "—".
     */
    private function field(string $label, string ...$values): void
    {
        $values = array_map(
            fn (string $value): string => trim($value) === ''
                ? '—'
                : rtrim((string) preg_replace('/^(?:[ \t]*(?:\r\n|\r|\n))+/', '', $value), " \t\r\n"),
            $values,
        );
        $lines = array_merge(...array_map(self::printableLines(...), $values));
        foreach ($lines as $index => $line) {
            $prefix = str_pad($index === 0 ? "{$label}:" : '', self::LABEL_WIDTH);
            // Only spaces and tabs are trimmed: escaping keeps trailing backslashes as NUL placeholders.
            $this->line(rtrim($prefix . $line, " \t"));
        }
    }

    /**
     * Split text into lines that print as written: console markup is escaped, and control characters other than tabs,
     * including the C1 controls U+0080 to U+009F, are shown as \xNN so that they can't act on the terminal.
     *
     * @return array<string>
     */
    private static function printableLines(string $text): array
    {
        return array_map(
            fn (string $line): string => OutputFormatter::escape((string) preg_replace_callback(
                '/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/',
                fn (array $match): string => sprintf('\x%02X', ord($match[0][-1])),
                $line,
            )),
            explode("\n", str_replace(["\r\n", "\r"], "\n", $text)),
        );
    }

    private function showBuild(Submission $submission): void
    {
        $build = $submission->build;
        if ($build === null) {
            $this->field('Build', '—');
            return;
        }

        $description = "{$build->name} ({$build->id})";
        if ($build->site !== null) {
            $description .= ", site {$build->site->name}";
        }
        $description .= ", stamp {$build->stamp}";
        if ($build->subProject !== null) {
            $description .= ", subproject {$build->subProject->name}";
        }
        $this->field('Build', $description, url("/builds/{$build->id}"));
    }

    private static function describeStatus(Submission $submission): string
    {
        $status = strtolower($submission->status->value);
        if ($submission->attempts === 0) {
            return $status;
        }

        return match ($submission->status) {
            SubmissionStatus::PROCESSING => "{$status} (attempt {$submission->attempts})",
            default => "{$status} after {$submission->attempts} " . Str::plural('attempt', $submission->attempts),
        };
    }

    private function showTimes(Submission $submission): void
    {
        $this->field('Received', self::formatTime($submission->received_at));

        if ($submission->status === SubmissionStatus::QUEUED && $submission->next_attempt_at !== null) {
            $relative = $submission->next_attempt_at->diffForHumans(['parts' => 2]);
            $this->field('Next attempt', self::formatTime($submission->next_attempt_at) . " ({$relative})");
        }

        $started = $submission->started_at;
        $this->field('Started', $started === null
            ? '—'
            : self::formatTime($started) . ' (waited ' . self::duration($submission->received_at, $started) . ')');

        $finished = $submission->finished_at;
        if ($finished !== null) {
            $took = $started === null ? '' : ' (took ' . self::duration($started, $finished) . ')';
            $this->field('Finished', self::formatTime($finished) . $took);
        } elseif ($submission->status === SubmissionStatus::PROCESSING && $started !== null) {
            $this->field('Finished', '— (running for ' . self::duration($started, Carbon::now()) . ')');
        } else {
            $this->field('Finished', '—');
        }
    }

    private static function formatTime(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d H:i:s') . ' UTC';
    }

    /**
     * The time from one moment to another, negative if the second comes first, as it can when the web server's and the
     * worker's clocks disagree.  Only times under a second are shown in milliseconds.
     */
    private static function duration(Carbon $from, Carbon $to): string
    {
        $options = ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2];
        if (abs($from->diffInMilliseconds($to)) < 1000) {
            $options['minimumUnit'] = 'ms';
        }
        return ($to->lessThan($from) ? '-' : '') . $from->diffForHumans($to, $options);
    }

    /**
     * The file's path, and its size in kilobytes, rounded up, if storage has it there.  A failure to check is shown with
     * its cause rather than stopping the command.
     */
    private static function describeFile(string $path): string
    {
        try {
            if (!Storage::fileExists($path)) {
                return "{$path} (not found)";
            }
            return "{$path} (" . number_format((int) ceil(Storage::size($path) / 1024)) . ' KB)';
        } catch (Throwable $e) {
            // Storage errors, such as the AWS SDK's, can spread their cause over several lines.
            $message = trim($e->getPrevious()?->getMessage() ?? '');
            if ($message === '') {
                $message = trim($e->getMessage());
            }
            $cause = rtrim((string) preg_replace('/\s+/', ' ', $message), '. ');
            return "{$path} (could not be checked: {$cause})";
        }
    }

    private function showError(?string $error): void
    {
        $error = rtrim($error ?? '');
        if ($error === '') {
            $this->field('Error', '—');
            return;
        }

        $this->line('Error:');
        foreach (self::printableLines($error) as $line) {
            $this->line(rtrim("  {$line}", " \t"));
        }
    }
}
