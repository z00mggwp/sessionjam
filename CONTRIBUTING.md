# Contributing

Everything is in `sessionjam.php`: the first half measures, the second half is the report. It has to stay one file that works with PHP 7.4.

`bash tests/run.sh` needs PHP and curl on Linux or macOS. With `FPM=php-fpm8.4 bash tests/run.sh` it uses nginx and PHP-FPM.

It must never change what a program does. If you touch the part that measures, add what you changed to `tests/same.php`.
