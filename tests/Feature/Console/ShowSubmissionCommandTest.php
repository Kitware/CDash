<?php

namespace Tests\Feature\Console;

use App\Enums\SubmissionStatus;
use App\Models\Build;
use App\Models\Project;
use App\Models\Site;
use App\Models\Submission;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToRetrieveMetadata;
use Mockery;
use RuntimeException;
use Tests\TestCase;
use Tests\Traits\CreatesProjects;

class ShowSubmissionCommandTest extends TestCase
{
    use CreatesProjects;
    use DatabaseTransactions;

    private Project $project;
    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
        $this->project = $this->makePublicProject();
        $this->site = Site::factory()->create();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeBuild(array $attributes = []): Build
    {
        return $this->project->builds()->create($attributes + [
            'name' => 'linux-release',
            'uuid' => Str::uuid()->toString(),
            'siteid' => $this->site->id,
            'stamp' => '20261123-1400-Nightly',
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeSubmission(array $attributes = []): Submission
    {
        return Submission::factory()->create($attributes + [
            'projectid' => $this->project->id,
            'path' => 'failed/linux-release_Test.xml',
            'received_at' => Carbon::parse('2026-11-23 14:02:11', 'UTC'),
            'next_attempt_at' => Carbon::parse('2026-11-23 14:02:11', 'UTC'),
        ]);
    }

    private function show(string $id): PendingCommand
    {
        $command = $this->artisan('submission:show', ['id' => $id]);
        self::assertInstanceOf(PendingCommand::class, $command);
        return $command;
    }

    private static function field(string $label, string $value): string
    {
        return str_pad("{$label}:", 17) . $value;
    }

    public function testShowsFailedSubmission(): void
    {
        $build = $this->makeBuild();
        $submission = $this->makeSubmission([
            'buildid' => $build->id,
            'type' => 'Test',
            'status' => SubmissionStatus::FAILED,
            'attempts' => 1,
            'started_at' => Carbon::parse('2026-11-23 14:02:13', 'UTC'),
            'finished_at' => Carbon::parse('2026-11-23 14:02:16', 'UTC'),
            'error' => "Unable to parse the file: premature end of data in tag <Testing>\n  <info>Line 2</info>",
        ]);
        Storage::put('failed/linux-release_Test.xml', str_repeat('x', 2048));

        self::assertSame(Command::SUCCESS, Artisan::call('submission:show', ['id' => $submission->id]));
        self::assertSame(implode("\n", [
            "ID:              {$submission->id}",
            "Project:         {$this->project->name} ({$this->project->id})",
            "Build:           linux-release ({$build->id}), site {$this->site->name}, stamp 20261123-1400-Nightly",
            '                 ' . url("/builds/{$build->id}"),
            'File type:       Test',
            'Client filename: —',
            'Status:          failed after 1 attempt',
            'Received:        2026-11-23 14:02:11 UTC',
            'Started:         2026-11-23 14:02:13 UTC (waited 2 seconds)',
            'Finished:        2026-11-23 14:02:16 UTC (took 3 seconds)',
            'File:            failed/linux-release_Test.xml (2 KB)',
            'Error:',
            '  Unable to parse the file: premature end of data in tag <Testing>',
            '    <info>Line 2</info>',
        ]) . "\n", Artisan::output());
    }

    /**
     * Escaping keeps a trailing backslash as a placeholder until the line is printed, so trimming mustn't remove it.
     */
    public function testShowsTrailingBackslashes(): void
    {
        $submission = $this->makeSubmission([
            'type' => 'GcovTar',
            'filename' => 'C:\\builds\\',
            'status' => SubmissionStatus::FAILED,
            'error' => "Unable to read C:\\builds\\\nfrom C:\\data\\\\",
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Client filename', 'C:\\builds\\'))
            ->expectsOutput('  Unable to read C:\\builds\\')
            ->expectsOutput('  from C:\\data\\\\')
            ->assertSuccessful();
    }

    public function testShowsValueSurroundedByLineBreaksOnOneLine(): void
    {
        $submission = $this->makeSubmission(['type' => 'GcovTar', 'filename' => " \n\ngcov.tar\n\t "]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Client filename', 'gcov.tar'))
            ->expectsOutput(self::field('Status', 'queued'))
            ->doesntExpectOutput('')
            ->assertSuccessful();
    }

    public function testShowsSubmissionWithoutBuild(): void
    {
        $submission = $this->makeSubmission();

        $this->show($submission->id)
            ->expectsOutput(self::field('Build', '—'))
            ->doesntExpectOutputToContain('/builds/')
            ->assertSuccessful();
    }

    public function testShowsSubprojectOfBuild(): void
    {
        $subproject = $this->project->subprojects()->create([
            'groupid' => -1,
            'name' => 'Core',
        ]);
        $build = $this->makeBuild(['subprojectid' => $subproject->id]);
        $submission = $this->makeSubmission(['buildid' => $build->id]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Build', "linux-release ({$build->id}), site {$this->site->name}, stamp 20261123-1400-Nightly, subproject Core"))
            ->assertSuccessful();
    }

    public function testShowsBuildWithoutSite(): void
    {
        $build = $this->makeBuild(['siteid' => null]);
        $submission = $this->makeSubmission(['buildid' => $build->id]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Build', "linux-release ({$build->id}), stamp 20261123-1400-Nightly"))
            ->assertSuccessful();
    }

    public function testShowsDataFile(): void
    {
        $submission = $this->makeSubmission(['type' => 'GcovTar', 'filename' => 'x7é日©q.tar']);

        $this->show($submission->id)
            ->expectsOutput(self::field('File type', 'GcovTar'))
            ->expectsOutput(self::field('Client filename', 'x7é日©q.tar'))
            ->assertSuccessful();
    }

    /**
     * Values come from uploads, so text that looks like console formatting is shown as it is.
     */
    public function testShowsValuesThatLookLikeConsoleTags(): void
    {
        $submission = $this->makeSubmission(['type' => 'GcovTar', 'filename' => '<info>gcov</info>.tar']);

        $this->show($submission->id)
            ->expectsOutput(self::field('Client filename', '<info>gcov</info>.tar'))
            ->assertSuccessful();
    }

    /**
     * A line break in a value continues it on an indented line rather than starting what looks like another field, and
     * control characters are shown rather than sent to the terminal.
     */
    public function testShowsLineBreaksAndControlCharactersInValuesSafely(): void
    {
        $submission = $this->makeSubmission([
            'type' => 'GcovTar',
            'filename' => "gcov\e[2J\u{009B}2J\u{0085}.tar\nStatus:          done",
            'status' => SubmissionStatus::FAILED,
            'error' => "Unable to read gcov\e[2J.tar\tfrom storage",
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Client filename', 'gcov\x1B[2J\x9B2J\x85.tar'))
            ->expectsOutput('                 Status:          done')
            ->expectsOutput("  Unable to read gcov\\x1B[2J.tar\tfrom storage")
            ->assertSuccessful();
    }

    public function testShowsSubmissionWaitingForFirstAttempt(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 14:02:21', 'UTC'));
        $submission = $this->makeSubmission();

        $this->show($submission->id)
            ->expectsOutput(self::field('Status', 'queued'))
            ->expectsOutput(self::field('Received', '2026-11-23 14:02:11 UTC'))
            ->expectsOutput(self::field('Next attempt', '2026-11-23 14:02:11 UTC (10 seconds ago)'))
            ->expectsOutput(self::field('Started', '—'))
            ->expectsOutput(self::field('Finished', '—'))
            ->assertSuccessful();
    }

    /**
     * A Done.xml file waiting for its build's other files is queued again with a delay, keeping when its last attempt
     * started.
     */
    public function testShowsSubmissionQueuedForAnotherAttempt(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 14:05:00', 'UTC'));
        $submission = $this->makeSubmission([
            'type' => 'Done',
            'attempts' => 2,
            'started_at' => Carbon::parse('2026-11-23 14:04:00', 'UTC'),
            'next_attempt_at' => Carbon::parse('2026-11-23 14:05:30', 'UTC'),
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Status', 'queued after 2 attempts'))
            ->expectsOutput(self::field('Received', '2026-11-23 14:02:11 UTC'))
            ->expectsOutput(self::field('Next attempt', '2026-11-23 14:05:30 UTC (30 seconds from now)'))
            ->expectsOutput(self::field('Started', '2026-11-23 14:04:00 UTC (waited 1 minute 49 seconds)'))
            ->expectsOutput(self::field('Finished', '—'))
            ->assertSuccessful();
    }

    public function testShowsSubmissionBeingProcessed(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 14:05:13', 'UTC'));
        $submission = $this->makeSubmission([
            'status' => SubmissionStatus::PROCESSING,
            'attempts' => 1,
            'started_at' => Carbon::parse('2026-11-23 14:02:13', 'UTC'),
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Status', 'processing (attempt 1)'))
            ->expectsOutput(self::field('Finished', '— (running for 3 minutes)'))
            ->doesntExpectOutputToContain('Next attempt')
            ->assertSuccessful();
    }

    public function testShowsSubmissionDoneAfterSeveralAttempts(): void
    {
        $submission = $this->makeSubmission([
            'status' => SubmissionStatus::DONE,
            'attempts' => 3,
            'started_at' => Carbon::parse('2026-11-23 14:10:00', 'UTC'),
            'finished_at' => Carbon::parse('2026-11-23 14:10:01', 'UTC'),
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Status', 'done after 3 attempts'))
            ->expectsOutput(self::field('Error', '—'))
            ->assertSuccessful();
    }

    /**
     * A file whose job fails before claiming it, for example because the claim itself fails, has no attempts and was
     * never started.
     */
    public function testShowsSubmissionThatFailedBeforeItsFirstAttempt(): void
    {
        $submission = $this->makeSubmission([
            'status' => SubmissionStatus::FAILED,
            'finished_at' => Carbon::parse('2026-11-23 14:02:12', 'UTC'),
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Status', 'failed'))
            ->expectsOutput(self::field('Started', '—'))
            ->expectsOutput(self::field('Finished', '2026-11-23 14:02:12 UTC'))
            ->assertSuccessful();
    }

    public function testShowsDurationsUnderASecondInMilliseconds(): void
    {
        $submission = $this->makeSubmission([
            'status' => SubmissionStatus::DONE,
            'attempts' => 1,
            'started_at' => Carbon::parse('2026-11-23 14:02:11.250', 'UTC'),
            'finished_at' => Carbon::parse('2026-11-23 14:02:11.750', 'UTC'),
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Started', '2026-11-23 14:02:11 UTC (waited 250 milliseconds)'))
            ->expectsOutput(self::field('Finished', '2026-11-23 14:02:11 UTC (took 500 milliseconds)'))
            ->assertSuccessful();
    }

    /**
     * The web server records when a file is received and the worker when it starts, so their clocks can disagree.
     */
    public function testShowsNegativeDurationWhenClocksDisagree(): void
    {
        $submission = $this->makeSubmission([
            'status' => SubmissionStatus::PROCESSING,
            'attempts' => 1,
            'started_at' => Carbon::parse('2026-11-23 14:02:10.500', 'UTC'),
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Started', '2026-11-23 14:02:10 UTC (waited -500 milliseconds)'))
            ->assertSuccessful();
    }

    public function testShowsBlankValuesAsNone(): void
    {
        $submission = $this->makeSubmission(['type' => 'GcovTar', 'filename' => ' ', 'status' => SubmissionStatus::FAILED, 'error' => " \n\t"]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Client filename', '—'))
            ->expectsOutput(self::field('Error', '—'))
            ->assertSuccessful();
    }

    public function testShowsLongDurationsWithoutMilliseconds(): void
    {
        $submission = $this->makeSubmission([
            'status' => SubmissionStatus::DONE,
            'attempts' => 1,
            'started_at' => Carbon::parse('2026-11-23 14:02:16.250', 'UTC'),
            'finished_at' => Carbon::parse('2026-11-23 15:02:16.750', 'UTC'),
        ]);

        $this->show($submission->id)
            ->expectsOutput(self::field('Started', '2026-11-23 14:02:16 UTC (waited 5 seconds)'))
            ->expectsOutput(self::field('Finished', '2026-11-23 15:02:16 UTC (took 1 hour)'))
            ->assertSuccessful();
    }

    public function testShowsEmptyErrorAsNone(): void
    {
        $submission = $this->makeSubmission(['status' => SubmissionStatus::FAILED, 'error' => '']);

        $this->show($submission->id)
            ->expectsOutput(self::field('Error', '—'))
            ->assertSuccessful();
    }

    public function testShowsEachLineOfErrorWithWindowsLineEndings(): void
    {
        $submission = $this->makeSubmission(['status' => SubmissionStatus::FAILED, 'error' => "First line\r\nSecond line"]);

        $this->show($submission->id)
            ->expectsOutput('Error:')
            ->expectsOutput('  First line')
            ->expectsOutput('  Second line')
            ->assertSuccessful();
    }

    public function testShowsErrorWithoutTrailingWhitespace(): void
    {
        $submission = $this->makeSubmission([
            'status' => SubmissionStatus::FAILED,
            'error' => "Unable to read the file\n\nSee the log for details  \n",
        ]);

        $this->show($submission->id)
            ->expectsOutput('  Unable to read the file')
            ->expectsOutput('  See the log for details')
            ->doesntExpectOutput('  ')
            ->assertSuccessful();
    }

    public function testShowsFileSizeRoundedUpToWholeKilobytes(): void
    {
        $submission = $this->makeSubmission();
        Storage::put('failed/linux-release_Test.xml', str_repeat('x', 1024 * 1024 + 1));

        $this->show($submission->id)
            ->expectsOutput(self::field('File', 'failed/linux-release_Test.xml (1,025 KB)'))
            ->assertSuccessful();
    }

    public function testShowsEmptyFileAsZeroKilobytes(): void
    {
        $submission = $this->makeSubmission();
        Storage::put('failed/linux-release_Test.xml', '');

        $this->show($submission->id)
            ->expectsOutput(self::field('File', 'failed/linux-release_Test.xml (0 KB)'))
            ->assertSuccessful();
    }

    public function testSaysWhenFileIsNotFound(): void
    {
        $submission = $this->makeSubmission(['path' => 'parsed/linux-release_Build.xml']);

        $this->show($submission->id)
            ->expectsOutput(self::field('File', 'parsed/linux-release_Build.xml (not found)'))
            ->assertSuccessful();
    }

    /**
     * Use an S3 disk with the given settings as the default disk.
     *
     * @param array<string, mixed> $settings
     */
    private static function useS3(array $settings): void
    {
        Config::set('filesystems.disks.s3', $settings + [
            'driver' => 's3',
            'key' => 'key',
            'secret' => 'secret',
            'region' => 'us-east-1',
            'bucket' => 'cdash',
            'use_path_style_endpoint' => true,
        ]);
        Config::set('filesystems.default', 's3');
        Storage::forgetDisk('s3');
    }

    /**
     * A storage error can spread its cause over several lines, which are shown as one.
     */
    public function testShowsTheCauseWhenStorageCannotBeChecked(): void
    {
        $submission = $this->makeSubmission(['error' => 'Unable to read the file']);
        $disk = Mockery::mock(Storage::disk())->makePartial();
        $disk->shouldReceive('fileExists')->andThrow(UnableToCheckFileExistence::forLocation(
            'failed/linux-release_Test.xml',
            new RuntimeException("Unable to connect:\n  connection refused.\n"),
        ));
        Storage::set(Config::string('filesystems.default'), $disk);

        $this->show($submission->id)
            ->expectsOutput(self::field('File', 'failed/linux-release_Test.xml (could not be checked: Unable to connect: connection refused)'))
            ->expectsOutput('  Unable to read the file')
            ->assertSuccessful();
    }

    public function testShowsTheStorageErrorWhenItsCauseIsBlank(): void
    {
        $submission = $this->makeSubmission();
        $disk = Mockery::mock(Storage::disk())->makePartial();
        $disk->shouldReceive('fileExists')->andThrow(UnableToCheckFileExistence::forLocation(
            'failed/linux-release_Test.xml',
            new RuntimeException(' '),
        ));
        Storage::set(Config::string('filesystems.default'), $disk);

        $this->show($submission->id)
            ->expectsOutput(self::field('File', 'failed/linux-release_Test.xml (could not be checked: Unable to check existence for: failed/linux-release_Test.xml)'))
            ->assertSuccessful();
    }

    public function testShowsTheRestWhenS3CannotBeReached(): void
    {
        $submission = $this->makeSubmission(['error' => 'Unable to read the file']);
        self::useS3(['endpoint' => 'http://127.0.0.1:1']);

        $this->show($submission->id)
            ->expectsOutputToContain(self::field('File', 'failed/linux-release_Test.xml (could not be checked: Error executing "HeadObject" on "http://127.0.0.1:1/cdash/failed/linux-release_Test.xml"; AWS HTTP error: cURL error 7: '))
            ->expectsOutput('  Unable to read the file')
            ->assertSuccessful();
    }

    /**
     * A misconfigured disk, such as S3 without a region, fails when it's first used.
     */
    public function testShowsTheRestWhenS3IsMisconfigured(): void
    {
        $submission = $this->makeSubmission(['error' => 'Unable to read the file']);
        self::useS3(['region' => '']);

        $this->show($submission->id)
            ->expectsOutputToContain(self::field('File', 'failed/linux-release_Test.xml (could not be checked: Missing required client configuration options: region: (string) A "region" configuration value is required'))
            ->expectsOutput('  Unable to read the file')
            ->assertSuccessful();
    }

    /**
     * The file can be moved or deleted between checking that it exists and reading its size.
     */
    public function testShowsTheRestWhenFileSizeCannotBeRead(): void
    {
        $submission = $this->makeSubmission(['error' => 'Unable to read the file']);
        $disk = Mockery::mock(Storage::disk())->makePartial();
        $disk->shouldReceive('fileExists')->andReturn(true);
        $disk->shouldReceive('size')->andThrow(UnableToRetrieveMetadata::fileSize('failed/linux-release_Test.xml', 'it no longer exists'));
        Storage::set(Config::string('filesystems.default'), $disk);

        $this->show($submission->id)
            ->expectsOutput(self::field('File', 'failed/linux-release_Test.xml (could not be checked: Unable to retrieve the file_size for file at location: failed/linux-release_Test.xml. it no longer exists)'))
            ->expectsOutput('  Unable to read the file')
            ->assertSuccessful();
    }

    public function testRejectsMalformedId(): void
    {
        $this->show('<info>019ab4c2</info>')
            ->expectsOutput('<info>019ab4c2</info> is not a valid submission ID')
            ->assertFailed();
    }

    public function testRejectsUnknownId(): void
    {
        $id = Str::uuid7()->toString();

        $this->show($id)
            ->expectsOutput("Submission {$id} does not exist")
            ->assertFailed();
    }
}
