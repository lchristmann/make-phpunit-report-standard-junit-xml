<?php

/**
 * This script transforms a PHPUnit JUnit XML report into a flat JUnit XML report:
 * 1. Every <testcase> ends up in exactly one <testsuite> directly below <testsuites>,
 *    usually the one of its test class, however deeply PHPUnit had nested it.
 * 2. The totals on <testsuite> and <testsuites> are counted from those test cases.
 * 3. The "class" attribute is removed from <testcase> elements in favour of "classname".
 * 4. Data set test cases without "classname" and "file" (PHPUnit 4, 5 and early 6) get
 *    both from the suite of their test class.
 *
 * The script accepts two mandatory parameters:
 * - input file path (relative or absolute)
 * - output file path (relative or absolute)
 *
 * It exits with 1 if it cannot read the input or write the output.
 */

const TOTALS = ['tests', 'assertions', 'errors', 'failures', 'skipped', 'time'];

function fail(string $message): never
{
    fwrite(STDERR, "Error: $message\n");
    exit(1);
}

function loadReport(string $file): DOMDocument
{
    if (!is_file($file)) {
        fail("Input file '$file' not found.");
    }

    libxml_use_internal_errors(true);
    $report = new DOMDocument();
    $report->preserveWhiteSpace = false;

    if (filesize($file) === 0 || !$report->load($file, LIBXML_NONET)) {
        $error = libxml_get_last_error();
        fail("Failed to load XML file '$file'" . ($error ? ': ' . trim($error->message) : '.'));
    }

    if (!in_array($report->documentElement->nodeName, ['testsuites', 'testsuite'], true)) {
        fail("'$file' is not a JUnit XML report.");
    }

    return $report;
}

/**
 * The suite a test case belongs to: the closest one with a "file" attribute, which
 * PHPUnit only sets on test classes. Suites of data providers don't have it.
 *
 * Test cases without a class (PHPT) belong to no test class, although PHPUnit 11
 * can nest them in one. They stay with the closest suite that has no file.
 */
function owningSuite(DOMElement $testcase): DOMElement
{
    $hasClass = $testcase->hasAttribute('class') || $testcase->hasAttribute('classname');
    $fallback = null;

    for ($node = $testcase->parentNode; $node->nodeName === 'testsuite'; $node = $node->parentNode) {
        if (!$node->hasAttribute('file')) {
            $fallback ??= $node;
        } elseif (
            $hasClass
            || !$testcase->hasAttribute('file')
            || $testcase->getAttribute('file') === $node->getAttribute('file')
        ) {
            return $node;
        }
    }

    return $fallback ?? $testcase->parentNode;
}

/** @param list<DOMElement> $testcases */
function countTotals(array $testcases): array
{
    $totals = array_fill_keys(TOTALS, 0);

    foreach ($testcases as $testcase) {
        $totals['tests']++;
        $totals['assertions'] += (int) $testcase->getAttribute('assertions');
        $totals['time'] += (float) $testcase->getAttribute('time');

        foreach (['errors' => 'error', 'failures' => 'failure', 'skipped' => 'skipped'] as $total => $result) {
            $totals[$total] += $testcase->getElementsByTagName($result)->length > 0 ? 1 : 0;
        }
    }

    $totals['time'] = sprintf('%F', $totals['time']);

    return $totals;
}

function setAttributes(DOMElement $element, iterable $attributes): void
{
    foreach ($attributes as $name => $value) {
        $element->setAttribute($name, (string) $value);
    }
}

/**
 * PHPUnit can count tests for which it writes no <testcase>, e.g. when a whole class
 * is skipped. Those cannot be carried over, so tell the user about them.
 */
function warnAboutMissingTestCases(DOMDocument $report): void
{
    $xpath = new DOMXPath($report);
    $affected = [];

    foreach ($xpath->query('//testsuite') as $suite) {
        $actual = countTotals(iterator_to_array($suite->getElementsByTagName('testcase')));

        foreach (['tests', 'errors', 'failures', 'skipped'] as $total) {
            if ((int) $suite->getAttribute($total) > $actual[$total]) {
                $affected[] = $suite;
                break;
            }
        }
    }

    foreach ($affected as $suite) {
        // Only name the innermost suite, not all of its parents too.
        foreach ($affected as $other) {
            if ($other !== $suite && str_starts_with($other->getNodePath(), $suite->getNodePath() . '/')) {
                continue 2;
            }
        }

        fwrite(STDERR, "Warning: suite '{$suite->getAttribute('name')}' counts more tests than it has "
            . "<testcase> elements. The totals in the output only cover existing test cases.\n");
    }
}

function flattenReport(DOMDocument $source): DOMDocument
{
    $target = new DOMDocument('1.0', 'UTF-8');
    $target->formatOutput = true;
    $root = $target->appendChild($target->createElement('testsuites'));

    // Take the name of the run from the existing root or the suite wrapping everything.
    $xpath = new DOMXPath($source);
    $name = $source->documentElement->getAttribute('name')
        ?: $xpath->evaluate('string(/testsuites[count(testsuite) = 1]/testsuite[testsuite and not(@file)]/@name)');
    if ($name !== '') {
        $root->setAttribute('name', $name);
    }

    $suites = [];
    $testcasesBySuite = [];
    $allTestcases = [];

    foreach ($xpath->query('//testcase') as $testcase) {
        $owner = owningSuite($testcase);
        $key = $owner->getAttribute('name') . "\0" . $owner->getAttribute('file');

        if (!isset($suites[$key])) {
            $suites[$key] = $root->appendChild($target->createElement('testsuite'));
            foreach ($owner->attributes as $attribute) {
                $suites[$key]->setAttribute($attribute->nodeName, $attribute->nodeValue);
            }
            // Keep <properties>, <system-out> and the like of the suite itself.
            foreach ($xpath->query('*[not(self::testsuite or self::testcase)]', $owner) as $child) {
                $suites[$key]->appendChild($target->importNode($child, true));
            }
        }

        $copy = $suites[$key]->appendChild($target->importNode($testcase, true));
        if ($copy->hasAttribute('class')) {
            if (!$copy->hasAttribute('classname')) {
                $copy->setAttribute('classname', str_replace('\\', '.', $copy->getAttribute('class')));
            }
            $copy->removeAttribute('class');
        }
        // Old PHPUnit versions write neither for data sets. PHPT suites have no file.
        if (!$copy->hasAttribute('classname') && !$copy->hasAttribute('file') && $owner->hasAttribute('file')) {
            $copy->setAttribute('classname', str_replace('\\', '.', $owner->getAttribute('name')));
            $copy->setAttribute('file', $owner->getAttribute('file'));
        }

        $testcasesBySuite[$key][] = $copy;
        $allTestcases[] = $copy;
    }

    foreach ($suites as $key => $suite) {
        setAttributes($suite, countTotals($testcasesBySuite[$key]));
    }
    setAttributes($root, countTotals($allTestcases));

    return $target;
}

if ($argc < 3) {
    fwrite(STDERR, "Usage: php {$argv[0]} <input-file-path> <output-file-path>\n");
    exit(1);
}

[, $inputFile, $outputFile] = $argv;

$source = loadReport($inputFile);
warnAboutMissingTestCases($source);

if (@flattenReport($source)->save($outputFile) === false) {
    fail("Failed to save XML to '$outputFile'.");
}

echo "Transformed XML saved to: $outputFile\n";
