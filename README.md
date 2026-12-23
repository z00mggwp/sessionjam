> **Note:** This project is no longer actively developed. The code and releases stay available.

# sessionjam

A page is fast on its own, but sometimes it takes seconds. Often the reason is the PHP session: only one request at a time can use it. While one tab waits for a slow export, every other click of the same user waits too.

sessionjam shows who waits for whom, and which line to change.

```text
$ php sessionjam.php
9 requests with a session. 2 waited, 1.9 s in total

/export.php made others wait for 1.2 s
  It starts the session in /var/www/shop/export.php:2
  and keeps it for up to 1.5 s, until its end
  It never changed $_SESSION. Use session_start(['read_and_close' => true])
    /stats.php waited once, 1.2 s

/order.php/* made others wait for 699 ms
  It starts the session in /var/www/shop/order.php:2
  and keeps it for up to 1.0 s, until its end
  Call session_write_close() after the last change to $_SESSION
    /stats.php waited once, 699 ms
```

## Use it

It is one file without dependencies, for PHP 7.4 to 8.5. Get `sessionjam.php` from the [releases](https://github.com/z00mggwp/sessionjam/releases) and put it outside of the folder that your web server shows. Then set in `php.ini`, in the settings of the FPM pool or in `.user.ini`:

```ini
auto_prepend_file = /path/to/sessionjam.php
```

Restart PHP, click around, and look:

```sh
php sessionjam.php
php sessionjam.php --clear            # start again
php sessionjam.php --fail-above 0.5   # ends with 1 if a request waited longer than that
```

Or write `require '/path/to/sessionjam.php';` in the first line of your program. You need that for `php -S` with a router script before PHP 8.4, which skips `auto_prepend_file`.

**It finds nothing?** The log is `sessionjam.log` in the temporary folder, and services often have a `/tmp` of their own. Set the environment variable `SESSIONJAM_LOG` to a file that both can use. For FPM that is `env[SESSIONJAM_LOG] = /var/log/sessionjam.log` in the pool.

## What it does to your site

It puts a thin layer around the session handler that PHP uses already, measures, and passes everything on. A [test](tests/same.php) runs a program with all session functions with and without it and compares: also with strict mode, with sessions in folders, and with changes in a shutdown function.

- The log has the path of the page without the query, and never the id of a session
- It stops writing at 20 MB
- Take it out when you are done. It is for looking, not for keeping

## Limits

- Programs that set a session handler of their own cannot be measured. It tells you which pages those are
- Laravel does not use the sessions of PHP, so there is nothing to see
- `session.auto_start` starts the session before it can look
- "After the last change" is as exact as it gets. It cannot see which line changes `$_SESSION`
- Requests that were killed are not in the log

The tests open pages of a real server at the same time, the built-in one and nginx with PHP-FPM, and compare with the time that curl measures. Then they follow the advice, and the wait has to be gone.

## License

MIT
