<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConverterTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';
    private const SCRIPT = self::ROOT . '/fix-phpunit-junit-xml-report.php';
    private const PROJECT = __DIR__ . '/fixtures/project';

    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/junit-' . bin2hex(random_bytes(6));
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmp . '/*'));
        rmdir($this->tmp);
    }

    /** @return array<string, array{list<string>}> */
    public static function phpunitRuns(): array
    {
        return [
            'several configured suites' => [[]],
            'one configured suite' => [['--testsuite', 'Unit']],
            'single test file' => [[self::PROJECT . '/tests/Unit/OutcomesTest.php']],
            'filtered to data sets' => [['--filter', 'DataSets']],
        ];
    }

    #[DataProvider('phpunitRuns')]
    public function testKeepsEveryTestCaseAndItsResult(array $arguments): void
    {
        [$input, $output] = $this->convertPhpunitRun($arguments);

        $expected = $this->testCases($input);
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $this->testCases($output));
    }

    #[DataProvider('phpunitRuns')]
    public function testProducesOneFlatLevelOfSuites(array $arguments): void
    {
        [, $output] = $this->convertPhpunitRun($arguments);

        $this->assertSame(0, $output->query('//testsuite/testsuite')->length, 'nested suites');
        $this->assertSame(0, $output->query('/testsuites/testcase')->length, 'test cases outside a suite');
        $this->assertSame(0, $output->query('//testcase[not(parent::testsuite)]')->length);
    }

    #[DataProvider('phpunitRuns')]
    public function testTotalsMatchTheTestCases(array $arguments): void
    {
        [, $output] = $this->convertPhpunitRun($arguments);

        foreach ($output->query('/testsuites | /testsuites/testsuite') as $element) {
            $count = fn (string $path): int => $output->query($path, $element)->length;
            $this->assertSame((string) $count('.//testcase'), $element->getAttribute('tests'));
            $this->assertSame((string) $count('.//testcase[failure]'), $element->getAttribute('failures'));
            $this->assertSame((string) $count('.//testcase[error]'), $element->getAttribute('errors'));
            $this->assertSame((string) $count('.//testcase[skipped]'), $element->getAttribute('skipped'));
            $this->assertSame(
                (string) (int) $output->evaluate('sum(.//testcase/@assertions)', $element),
                $element->getAttribute('assertions'),
            );
            $this->assertEqualsWithDelta(
                $output->evaluate('sum(.//testcase/@time)', $element),
                (float) $element->getAttribute('time'),
                0.00001,
            );
        }
    }

    public function testGroupsDataSetsUnderTheirTestClass(): void
    {
        [, $output] = $this->convertPhpunitRun([]);

        $this->assertSame(
            3.0,
            $output->evaluate('count(//testsuite[@name="Fixture\Feature\SecondSuiteTest"]/testcase)'),
        );
    }

    public function testKeepsPhpunitsDottedClassname(): void
    {
        [, $output] = $this->convertPhpunitRun([]);

        $this->assertSame(0, $output->query('//testcase[@class]')->length);
        $this->assertGreaterThan(0, $output->query('//testcase[@classname="Fixture.Unit.OutcomesTest"]')->length);
        $this->assertSame(0, $output->query('//testcase[contains(@classname, "\\")]')->length);
    }

    public function testKeepsPhptTestsOutOfClassSuites(): void
    {
        [, $output] = $this->convertPhpunitRun([]);

        // PHPUnit 11 nests the PHPT test into the skipped class before it.
        $this->assertSame('', $output->evaluate('string(//testcase[@name="plain.phpt"]/../@file)'));
    }

    public function testWarnsWhenTotalsCountTestsWithoutATestCase(): void
    {
        file_put_contents($this->tmp . '/in.xml', <<<'XML'
            <testsuites>
              <testsuite name="All" tests="2" skipped="1">
                <testsuite name="RunsTest" file="RunsTest.php" tests="1" skipped="0">
                  <testcase name="testRuns" file="RunsTest.php" class="RunsTest"/>
                </testsuite>
                <testsuite name="SkippedTest" file="SkippedTest.php" tests="1" skipped="1"/>
              </testsuite>
            </testsuites>
            XML);

        [$exit, , $stderr] = $this->convert($this->tmp . '/in.xml', $this->tmp . '/out.xml');

        $this->assertSame(0, $exit);
        $this->assertSame(1, substr_count($stderr, 'Warning:'), $stderr);
        $this->assertStringContainsString("'SkippedTest'", $stderr);
    }

    public function testConvertingTwiceChangesNothing(): void
    {
        $this->convert($this->phpunitReport([]), $this->tmp . '/once.xml');
        $this->convert($this->tmp . '/once.xml', $this->tmp . '/twice.xml');

        $this->assertXmlFileEqualsXmlFile($this->tmp . '/once.xml', $this->tmp . '/twice.xml');
    }

    public function testConvertsTheDocumentedSample(): void
    {
        [$exit] = $this->convert(self::ROOT . '/phpunit-junit-xml-report.xml', $this->tmp . '/out.xml');

        $this->assertSame(0, $exit);
        $this->assertXmlStringEqualsXmlString(
            $this->withoutComments(self::ROOT . '/phpunit-junit-xml-report-target.xml'),
            $this->withoutComments($this->tmp . '/out.xml'),
        );
    }

    /** @return array<string, array{string}> reports of versions which leave data set cases incomplete */
    public static function legacyReports(): array
    {
        return [
            'PHPUnit 4.8' => [__DIR__ . '/fixtures/legacy/reports/phpunit-4.8.xml'],
            'PHPUnit 5.7' => [__DIR__ . '/fixtures/legacy/reports/phpunit-5.7.xml'],
            'PHPUnit 6.0' => [__DIR__ . '/fixtures/legacy/reports/phpunit-6.0.xml'],
        ];
    }

    #[DataProvider('legacyReports')]
    public function testKeepsEveryTestCaseOfLegacyReports(string $input): void
    {
        [$exit, , $stderr] = $this->convert($input, $this->tmp . '/out.xml');
        $this->assertSame(0, $exit, $stderr);

        $cases = function (DOMXPath $report): array {
            $cases = [];
            foreach ($report->query('//testcase') as $case) {
                $cases[] = implode('|', [
                    $case->getAttribute('name'),
                    $case->getAttribute('assertions'),
                    $case->getAttribute('time'),
                    trim($case->textContent),
                ]);
            }
            sort($cases);

            return $cases;
        };
        $output = $this->load($this->tmp . '/out.xml');

        $this->assertSame($cases($this->load($input)), $cases($output));
        $this->assertSame(0, $output->query('//testsuite/testsuite')->length, 'nested suites');
    }

    #[DataProvider('legacyReports')]
    public function testCompletesDataSetCasesOfLegacyReports(string $input): void
    {
        $this->convert($input, $this->tmp . '/out.xml');
        $output = $this->load($this->tmp . '/out.xml');

        $dataSets = $output->query('//testcase[contains(@name, "with data set")]');
        $this->assertSame(5, $dataSets->length);
        foreach ($dataSets as $case) {
            $suite = $case->parentNode;
            $this->assertSame(
                str_replace('\\', '.', $suite->getAttribute('name')),
                $case->getAttribute('classname'),
                $case->getAttribute('name'),
            );
            $this->assertSame($suite->getAttribute('file'), $case->getAttribute('file'));
            // The report doesn't say where the method is, so there's nothing to fill in.
            $this->assertFalse($case->hasAttribute('line'));
        }
    }

    /** @return array<string, array{?string}> */
    public static function badInputs(): array
    {
        return [
            'missing file' => [null],
            'empty file' => [''],
            'broken XML' => ['<testsuites><testsuite>'],
            'not a JUnit report' => ['<html/>'],
        ];
    }

    #[DataProvider('badInputs')]
    public function testRejectsBadInput(?string $content): void
    {
        $input = $this->tmp . '/in.xml';
        if ($content !== null) {
            file_put_contents($input, $content);
        }

        [$exit, $stdout, $stderr] = $this->convert($input, $this->tmp . '/out.xml');

        $this->assertSame(1, $exit);
        $this->assertSame('', $stdout);
        $this->assertStringStartsWith('Error: ', $stderr);
        $this->assertFileDoesNotExist($this->tmp . '/out.xml');
    }

    public function testFailsWhenTheOutputCannotBeWritten(): void
    {
        [$exit, , $stderr] = $this->convert(
            self::ROOT . '/phpunit-junit-xml-report.xml',
            $this->tmp . '/no-such-directory/out.xml',
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Error: ', $stderr);
    }

    public function testShowsUsageWithoutArguments(): void
    {
        [$exit, , $stderr] = $this->execute([PHP_BINARY, self::SCRIPT]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Usage:', $stderr);
    }

    /** @return array{DOMXPath, DOMXPath} */
    private function convertPhpunitRun(array $arguments): array
    {
        $input = $this->phpunitReport($arguments);
        [$exit, , $stderr] = $this->convert($input, $this->tmp . '/out.xml');
        $this->assertSame(0, $exit, $stderr);

        return [$this->load($input), $this->load($this->tmp . '/out.xml')];
    }

    /** Runs the installed PHPUnit on the fixture project, whose tests fail on purpose. */
    private function phpunitReport(array $arguments): string
    {
        $report = $this->tmp . '/phpunit.xml';
        [, $stdout, $stderr] = $this->execute([
            PHP_BINARY, self::ROOT . '/vendor/bin/phpunit',
            '--configuration', self::PROJECT . '/phpunit.xml',
            '--do-not-cache-result',
            '--log-junit', $report,
            ...$arguments,
        ]);
        $this->assertFileExists($report, $stdout . $stderr);

        return $report;
    }

    /** @return array{int, string, string} */
    private function convert(string $input, string $output): array
    {
        return $this->execute([PHP_BINARY, self::SCRIPT, $input, $output]);
    }

    /** @return array{int, string, string} exit code, stdout, stderr */
    private function execute(array $command): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    private function load(string $file): DOMXPath
    {
        $document = new DOMDocument();
        $this->assertTrue($document->load($file));

        return new DOMXPath($document);
    }

    /** @return list<string> every test case without "class", as comparable strings */
    private function testCases(DOMXPath $report): array
    {
        $cases = [];
        foreach ($report->query('//testcase') as $case) {
            $attributes = [];
            foreach ($case->attributes as $attribute) {
                if ($attribute->name !== 'class') {
                    $attributes[$attribute->name] = $attribute->value;
                }
            }
            ksort($attributes);
            $results = [];
            foreach ($report->query('*', $case) as $result) {
                $results[] = [$result->nodeName, $result->getAttribute('type'), $result->textContent];
            }
            $cases[] = json_encode([$attributes, $results]);
        }
        sort($cases);

        return $cases;
    }

    private function withoutComments(string $file): string
    {
        $report = $this->load($file);
        foreach (iterator_to_array($report->query('//comment()')) as $comment) {
            $comment->parentNode->removeChild($comment);
        }

        return $report->document->saveXML();
    }
}
