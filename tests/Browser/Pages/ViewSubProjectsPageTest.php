<?php

namespace Tests\Browser\Pages;

use Facebook\WebDriver\Remote\RemoteWebElement;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;

class ViewSubProjectsPageTest extends ProjectBuildsPageTestCase
{
    /**
     * The results in the project's row and in each SubProject's row, which are followed by the start time.
     */
    private const RESULT_COLUMNS = [
        'configure-errors',
        'configure-warnings',
        'configure-passed',
        'build-errors',
        'build-warnings',
        'build-passed',
        'tests-not-run',
        'tests-failed',
        'tests-passed',
    ];

    /**
     * Create a parent build and, like CTest does, a child build for a SubProject with the same results.
     *
     * @param array<string,int> $results
     */
    private function createSubProjectBuild(string $subproject_name, array $results, string $starttime = self::DATE . ' 12:00:00'): void
    {
        $subproject = $this->project->subprojects()->firstOrCreate(['name' => $subproject_name], ['groupid' => -1]);
        $parent = $this->createBuild(array_merge($results, ['starttime' => $starttime]));
        $this->createBuild(array_merge($results, [
            'name' => $parent->name,
            'starttime' => $starttime,
            'parentid' => $parent->id,
            'subprojectid' => $subproject->id,
        ]));
    }

    private function url(string $query = ''): string
    {
        return '/viewSubProjects.php?project=' . rawurlencode($this->project->name) . $query;
    }

    private function projectRow(Browser $browser): RemoteWebElement
    {
        $row = $browser->element('@project-row');
        self::assertNotNull($row, 'No project row.');
        return $row;
    }

    /**
     * @return array<string>
     */
    private function results(RemoteWebElement $row): array
    {
        return array_map(
            fn (string $column): string => trim($this->cell($row, $column)->getText()),
            [...self::RESULT_COLUMNS, 'start-time'],
        );
    }

    /**
     * How each result is highlighted.
     *
     * @return array<string>
     */
    private function statuses(RemoteWebElement $row): array
    {
        return array_map(
            fn (string $column): string => trim((string) $this->cell($row, $column)->getAttribute('class')),
            self::RESULT_COLUMNS,
        );
    }

    public function testShowsTheResultsOfTheProjectAndEachSubProject(): void
    {
        $this->project->banner = 'banner-' . Str::uuid()->toString();
        $this->project->save();

        $this->createSubProjectBuild('problems', [
            'configureerrors' => 1,
            'configurewarnings' => 0,
            'builderrors' => 0,
            'buildwarnings' => 2,
            'testnotrun' => 0,
            'testfailed' => 1,
            'testpassed' => 4,
        ]);
        $this->createSubProjectBuild('passed', [
            'configureerrors' => 0,
            'configurewarnings' => 0,
            'builderrors' => 0,
            'buildwarnings' => 0,
            'testnotrun' => 2,
            'testfailed' => 0,
            'testpassed' => 6,
        ], self::DATE . ' 13:00:00');
        // The builds of other days aren't counted.
        $this->createSubProjectBuild('problems', ['builderrors' => 5], '2025-01-10 12:00:00');
        $this->project->subprojects()->create(['name' => 'empty', 'groupid' => -1]);

        $this->browse(function (Browser $browser): void {
            $browser->visit($this->url('&date=' . self::DATE))
                ->waitFor('@subproject-row')
                ->assertSeeIn('@banner', (string) $this->project->banner)
                ->assertSeeIn('@project-row @project', $this->project->name);

            $project = $this->projectRow($browser);
            self::assertSame(['1', '0', '1', '0', '1', '1', '2', '1', '10', self::DATE . ' 13:00:00'], $this->results($project));
            self::assertSame(['error', 'normal', 'normal', 'normal', 'warning', 'normal', 'warning', 'error', 'normal'], $this->statuses($project));

            $rows = $this->rowsByCell($browser, '@subproject-table @subproject-row', 'subproject');
            self::assertEqualsCanonicalizing(['problems', 'passed', 'empty'], array_keys($rows));
            self::assertSame(['1', '0', '0', '0', '1', '0', '0', '1', '4', self::DATE . ' 12:00:00'], $this->results($rows['problems']));
            self::assertSame(['error', 'normal', 'normal', 'normal', 'warning', 'normal', 'normal', 'error', 'normal'], $this->statuses($rows['problems']));
            self::assertSame(['0', '0', '1', '0', '0', '1', '2', '0', '6', self::DATE . ' 13:00:00'], $this->results($rows['passed']));
            self::assertSame(['normal', 'normal', 'normal', 'normal', 'normal', 'normal', 'warning', 'normal', 'normal'], $this->statuses($rows['passed']));
            // The results of SubProjects without builds are left blank.
            self::assertSame(['', '', '', '', '', '', '', '', '', 'NA'], $this->results($rows['empty']));
            self::assertSame(['', '', '', '', '', '', '', '', ''], $this->statuses($rows['empty']));
        });
    }

    public function testShowsTheLatestDayOfEachSubProjectByDefault(): void
    {
        $this->createSubProjectBuild('recent', ['builderrors' => 1, 'buildwarnings' => 0]);
        $this->createSubProjectBuild('older', ['builderrors' => 0, 'buildwarnings' => 0], '2025-01-10 12:00:00');

        $this->browse(function (Browser $browser): void {
            $browser->visit($this->url())
                ->waitFor('@subproject-row');

            // The project's results are from the day of its latest build.
            $project = $this->projectRow($browser);
            self::assertSame(['', '', '', '1', '0', '0', '', '', '', self::DATE . ' 12:00:00'], $this->results($project));
            // Unlike the SubProjects' passed builds, the project's are only colored if there are any.
            self::assertSame(['', '', '', 'error', 'normal', '', '', '', ''], $this->statuses($project));

            $rows = $this->rowsByCell($browser, '@subproject-table @subproject-row', 'subproject');
            self::assertSame(['', '', '', '1', '0', '0', '', '', '', self::DATE . ' 12:00:00'], $this->results($rows['recent']));
            self::assertSame(['', '', '', 'error', 'normal', 'normal', '', '', ''], $this->statuses($rows['recent']));
            self::assertSame(['', '', '', '0', '0', '1', '', '', '', '2025-01-10 12:00:00'], $this->results($rows['older']));
        });
    }

    public function testSortsSubProjects(): void
    {
        $passed = ['builderrors' => 0, 'buildwarnings' => 0];
        $this->createSubProjectBuild('a', $passed, self::DATE . ' 12:00:00');
        $this->createSubProjectBuild('b', $passed, self::DATE . ' 13:00:00');
        $this->createSubProjectBuild('c', $passed, '2025-01-14 12:00:00');
        $this->project->subprojects()->create(['name' => 'd', 'groupid' => -1]);

        $this->browse(function (Browser $browser): void {
            $header = '@subproject-table @header-start-time';
            $rows = '@subproject-table @subproject-row @subproject';

            // The order saved by earlier versions of the page is used.
            $browser->visit($this->url('&date=' . self::DATE))
                ->addCookie('cdash_subproject_sort', '-name', null, [], false)
                ->refresh()
                ->waitFor('@subproject-row');
            $this->assertSortIndicator($browser, '@subproject-table @header-subproject', 'descending');
            $this->assertTexts($browser, $rows, ['d', 'c', 'b', 'a']);

            // SubProjects which have never submitted are listed last.
            $browser->click($header);
            $this->assertSortIndicator($browser, $header, 'descending');
            $this->assertTexts($browser, $rows, ['b', 'a', 'c', 'd']);

            $browser->click($header);
            $this->assertSortIndicator($browser, $header, 'ascending');
            $this->assertTexts($browser, $rows, ['c', 'a', 'b', 'd']);

            $browser->refresh()
                ->waitFor('@subproject-row');
            $this->assertSortIndicator($browser, $header, 'ascending');
            $this->assertTexts($browser, $rows, ['c', 'a', 'b', 'd']);
        });
    }

    public function testLinksToTheProjectsBuildsAndTheSubProjectDependencies(): void
    {
        // Project names may contain spaces.
        $this->project->name = 'Public Project ' . Str::uuid()->toString();
        $this->project->save();
        $this->project->subprojects()->create(['name' => 'subproject', 'groupid' => -1]);

        $this->browse(function (Browser $browser): void {
            $browser->visit($this->url('&date=' . self::DATE))
                ->waitFor('@subproject-row');

            $builds_url = 'index.php?project=' . urlencode($this->project->name) . '&date=' . self::DATE;
            self::assertStringEndsWith("/{$builds_url}", $this->href($browser, '@project-link'));
            self::assertStringEndsWith("/{$builds_url}&showfilters=1", $this->href($browser, '@project-filters-link'));

            $dependencies_url = '/projects/' . rawurlencode($this->project->name) . '/subprojects/dependencies?date=' . self::DATE;
            self::assertStringEndsWith($dependencies_url, $this->href($browser, '@dependencies-link'));
            $browser->click('@dependencies-link')
                ->waitForLocation('/projects/' . rawurlencode($this->project->name) . '/subprojects/dependencies')
                ->assertTitleContains('SubProject Dependencies');
        });
    }

    public function testNavigatesBetweenDays(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit($this->url('&date=' . self::DATE))
                ->waitFor('@header-nav-previous')
                ->waitFor('@calendar-toggle');

            $url = 'viewSubProjects.php?project=' . urlencode($this->project->name);
            self::assertStringEndsWith("/{$url}&date=2025-01-14", $this->href($browser, '@header-nav-previous'));
            self::assertStringEndsWith("/{$url}", $this->href($browser, '@header-nav-latest'));
            self::assertStringEndsWith("/{$url}&date=2025-01-16", $this->href($browser, '@header-nav-next'));
        });
    }

    public function testRejectsDatesInTheFuture(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit($this->url('&date=2999-01-01'))
                ->waitFor('@error-message')
                ->assertSeeIn('@error-message', 'CDash cannot predict the future (yet)')
                ->assertMissing('@project-row')
                ->assertMissing('@subproject-table');
        });
    }

    public function testNavigatesBetweenSubProjects(): void
    {
        $this->project->subprojects()->create(['name' => 'ThreadPool', 'groupid' => -1]);
        $this->project->subprojects()->create(['name' => 'Teuchos', 'groupid' => -1]);

        $this->browse(function (Browser $browser): void {
            $browser->visit("/viewSubProjects.php?project={$this->project->name}")
                ->waitForLink('ThreadPool')
                ->clickLink('ThreadPool')
                ->waitForLocation('/index.php')
                ->assertQueryStringHas('subproject', 'ThreadPool')
                ->assertQueryStringHas('project', $this->project->name)

                // The SubProjects link is in the header's dashboard menu, which opens on hover.
                ->mouseover('#navigation > li:first-child')
                ->clickLink('SubProjects')
                ->waitForLocation('/viewSubProjects.php')
                ->assertQueryStringHas('project', $this->project->name)

                ->waitForLink('Teuchos')
                ->clickLink('Teuchos')
                ->waitForLocation('/index.php')
                ->assertQueryStringHas('subproject', 'Teuchos')
                ->assertQueryStringHas('project', $this->project->name);
        });
    }
}
