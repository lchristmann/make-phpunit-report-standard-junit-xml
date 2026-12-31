# Make PHPUnit Report standard Junit XML

A PHP script which makes JUnit XML reports from **legacy PHPUnit versions (4, 5 and early 6)** easier to read for tools like [BrowserStack Test Reporting & Analytics](https://www.browserstack.com/docs/test-reporting-and-analytics/references/upload-junit-reports).

## Do you need it?

**On PHPUnit 7 or newer, probably not.** Upload your report as it is first. A PHPUnit 13 report showed up the same in BrowserStack with and without this script.

The old versions write incomplete entries for tests with data providers:

```xml
<!-- PHPUnit 5.7: no class, no file -->
<testcase name="testWithDataSets with data set &quot;one&quot;" assertions="1" time="0.000208"/>
```

BrowserStack doesn't list such test cases under their test file. With [a PHPUnit 5.7 report](tests/fixtures/legacy/reports/phpunit-5.7.xml), they showed up in separate groups such as `OutcomesTest::testWithDataSets`, without a class name. After the conversion, they were listed under `OutcomesTest.php`, together with the other tests of their class.

| PHPUnit | Data set test cases | `classname` attribute |
|---|---|---|
| 4.8, 5.7, 6.0 | only name, assertions and time | missing (only `class`) |
| 6.5 and newer | complete | present |

## Usage

The script needs PHP 8.2 or newer with the DOM extension. Your tests don't: it only reads the report, so with Docker you can use it next to a project on any PHP version.

1. Let PHPUnit write its report: `phpunit --log-junit report.xml`
2. Copy `fix-phpunit-junit-xml-report.php` next to the report and convert it:

   ```shell
   docker run --rm --user "$(id -u):$(id -g)" --volume "$PWD":/app --workdir /app php:8.5-cli \
       php fix-phpunit-junit-xml-report.php report.xml fixed-report.xml
   ```

   With PHP installed, `php fix-phpunit-junit-xml-report.php report.xml fixed-report.xml` is enough.

3. [Upload the result to BrowserStack](https://www.browserstack.com/docs/test-reporting-and-analytics/references/upload-junit-reports):

   ```shell
   curl -u "$BROWSERSTACK_USERNAME:$BROWSERSTACK_ACCESS_KEY" \
       -F "data=@fixed-report.xml" \
       -F "projectName=my-project" \
       -F "buildName=my-build" \
       https://upload-automation.browserstack.com/upload
   ```

## What the script does

- puts every `<testcase>` into one flat `<testsuite>`, usually the one of its test class, however deeply it was nested
- adds `classname` and `file` to data set test cases which have neither
- renames `class` to `classname` (with dots instead of backslashes), or drops it if `classname` is already there
- counts the totals on `<testsuite>` and `<testsuites>` from the test cases
- exits with `1` if it can't read the input or write the output

[`phpunit-junit-xml-report.xml`](phpunit-junit-xml-report.xml) is an example input, and [`phpunit-junit-xml-report-target.xml`](phpunit-junit-xml-report-target.xml) is what the script makes out of it.

There is no official JUnit XML standard. The output is flat, but it keeps attributes such as `file`, `line` and `assertions`, which strict schemas don't allow.

## Limits

The script can only carry over what PHPUnit writes into the report:

- PHPUnit 4.8 and 5.7 leave skipped and incomplete tests out of the report
- errors in `setUpBeforeClass`, `tearDownAfterClass` or a data provider can be missing from it, so keep relying on PHPUnit's exit code to fail your build
- PHPUnit can count tests without writing a `<testcase>` for them, e.g. when a whole class is skipped; the script then prints a warning, and the output totals don't include them

## Running the tests

```shell
docker run --rm --volume "$PWD":/app --workdir /app composer:2 sh -c "composer install && composer test"
```

The tests convert reports of the installed PHPUnit (11 to 13), created from a small project whose tests fail on purpose, and committed reports of PHPUnit 4.8, 5.7 and 6.0.

## License

[MIT](LICENSE)
