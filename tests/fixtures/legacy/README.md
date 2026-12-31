# Reports from old PHPUnit versions

`reports/` holds unedited `--log-junit` output of PHPUnit 4.8, 5.7 and 6.0 for the tests in `project/`.
Those versions don't run on current PHP, so the reports are committed instead of generated during the tests.

To regenerate one, run this from this directory, with `phpunit-5.phar` from <https://phar.phpunit.de> next to it:

```shell
docker run --rm --volume "$PWD":/legacy --workdir /legacy/project php:5.6-cli \
    php ../phpunit-5.phar --log-junit ../reports/phpunit-5.7.xml
```
