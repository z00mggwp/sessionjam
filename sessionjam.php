<?php
/**
 * sessionjam 0.1.0, https://github.com/z00mggwp/sessionjam, MIT license
 *
 * PHP lets only one request at a time use a session. This file measures which requests wait for that.
 *
 *   auto_prepend_file = /path/to/sessionjam.php     measures
 *   php sessionjam.php                              shows the result
 */

if (!class_exists('SessionJam', false)) {

    final class SessionJam extends SessionHandler implements SessionUpdateTimestampHandlerInterface
    {
        const VERSION = '0.1.0';
        const MAX_LOG = 20000000;
        /** Shorter waits are only the time to read the file */
        const WAIT = 0.01;

        private $now = null;
        private $used = false;
        private $path = '';
        /** What validateId() has read already: [id, data] */
        private $read = null;
        /** The handler of PHP that does the work */
        private $module;

        public static function log()
        {
            $log = getenv('SESSIONJAM_LOG') ?: (isset($_SERVER['SESSIONJAM_LOG']) ? $_SERVER['SESSIONJAM_LOG'] : '');
            return $log !== '' ? $log : rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sessionjam.log';
        }

        public static function install()
        {
            // Something else already looks after the session
            if (!extension_loaded('session') || session_status() !== PHP_SESSION_NONE || ini_get('session.save_handler') === 'user' || headers_sent()) {
                return;
            }
            $jam = new self();
            $jam->module = ini_get('session.save_handler');
            // false: PHP closes the session after the shutdown functions, as it does without sessionjam
            session_set_save_handler($jam, false);
            register_shutdown_function(function () use ($jam) {
                if (session_status() === PHP_SESSION_ACTIVE && !$jam->used) {
                    self::write_line(['own' => 1, 'url' => self::url()]);
                }
            });
        }

        #[\ReturnTypeWillChange]
        public function open($path, $name)
        {
            $this->used = true;
            $this->path = $path;
            $this->read = null;
            $this->now = ['from' => microtime(true), 'wait' => 0.0, 'got' => null, 'data' => '', 'changed' => false];
            return parent::open($path, $name);
        }

        #[\ReturnTypeWillChange]
        public function read($id)
        {
            // The lock is taken here
            $start = microtime(true);
            $data = $this->read !== null && $this->read[0] === $id ? $this->read[1] : parent::read($id);
            $this->read = null;
            $end = microtime(true);
            if ($this->now !== null) {
                if ($this->now['got'] === null) {
                    $this->now['from'] = $start - $this->now['wait'];
                    $this->now['got'] = $end;
                }
                $this->now['data'] = $data;
                // Not the id itself, somebody could use it to log in
                $this->now['key'] = substr(hash('sha256', 'sessionjam' . $id), 0, 12);
                $this->now['at'] = self::place(['session_start', 'session_regenerate_id', 'session_reset']);
            }
            return $data;
        }

        /**
         * Is there a session with this id? For session.use_strict_mode. If this was missing,
         * PHP would accept every id that somebody makes up
         */
        #[\ReturnTypeWillChange]
        public function validateId($id)
        {
            if ($this->module === 'files') {
                // session.save_path can be "/path" or "2;0600;/path", with files in /path/a/b/sess_ab...
                $parts = explode(';', $this->path);
                $folder = end($parts) !== '' ? end($parts) : sys_get_temp_dir();
                $depth = count($parts) > 1 ? (int) $parts[0] : 0;
                if (!preg_match('~^[a-zA-Z0-9,-]+$~D', $id) || strlen($id) <= $depth) {
                    return false;
                }
                for ($i = 0; $i < $depth; $i++) {
                    $folder .= '/' . $id[$i];
                }
                clearstatcache(true, "$folder/sess_$id");
                return is_file("$folder/sess_$id");
            }
            $start = microtime(true);
            $data = parent::read($id);
            $this->read = [$id, $data];
            if ($this->now !== null) {
                $this->now['wait'] += microtime(true) - $start;
            }
            return $data !== '' && $data !== false;
        }

        /** Called instead of write() when nothing has changed */
        #[\ReturnTypeWillChange]
        public function updateTimestamp($id, $data)
        {
            return parent::write($id, $data);
        }

        #[\ReturnTypeWillChange]
        public function write($id, $data)
        {
            if ($this->now !== null && $data !== $this->now['data']) {
                $this->now['changed'] = true;
            }
            return parent::write($id, $data);
        }

        #[\ReturnTypeWillChange]
        public function close()
        {
            $done = parent::close();
            $now = $this->now;
            $this->now = null;
            if ($now !== null && $now['got'] !== null) {
                self::write_line([
                    'key' => $now['key'], 'url' => self::url(), 'at' => $now['at'], 'end' => self::place(['session_write_close', 'session_commit']),
                    'from' => round($now['from'], 4), 'got' => round($now['got'], 4), 'free' => round(microtime(true), 4), 'changed' => $now['changed'],
                ]);
            }
            return $done;
        }

        /** The line that called one of these functions. Code of libraries is skipped if there is other code */
        private static function place(array $functions)
        {
            $first = '';
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
                if ($first === '' && (isset($frame['class']) || !in_array($frame['function'], $functions, true))) {
                    continue;
                }
                if (!isset($frame['file'])) {
                    continue;
                }
                $place = $frame['file'] . ':' . $frame['line'];
                if (!preg_match('~[/\\\\]vendor[/\\\\]~', $frame['file'])) {
                    return $place;
                }
                $first = $first === '' ? $place : $first;
            }
            return $first;
        }

        /** Without the query, there can be secrets in it. /orders/17 and /orders/18 are the same page */
        private static function url()
        {
            if (!isset($_SERVER['REQUEST_URI'])) {
                return isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
            }
            $path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
            return substr(preg_replace('~/(\d+|[0-9a-f]{8}-[0-9a-f-]{27}|[0-9a-f]{24,})(?=/|$)~i', '/*', $path), 0, 200);
        }

        private static function write_line(array $line)
        {
            // Nothing that goes wrong here may reach the error handler of the program
            set_error_handler(function () {
                return true;
            });
            $log = self::log();
            if (!is_link($log) && (!is_file($log) || filesize($log) <= self::MAX_LOG)) {
                file_put_contents($log, json_encode($line, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);
            }
            restore_error_handler();
        }

        // From here on: the report

        /** Who made whom wait, and for how long */
        public static function blame(array $lines)
        {
            $sessions = [];
            foreach ($lines as $line) {
                $sessions[$line['key']][] = $line;
            }
            $blame = [];
            foreach ($sessions as $key => $uses) {
                foreach ($uses as $i => $waiter) {
                    if ($waiter['got'] - $waiter['from'] < self::WAIT) {
                        continue;
                    }
                    foreach ($uses as $j => $holder) {
                        $time = min($holder['free'], $waiter['got']) - max($holder['got'], $waiter['from']);
                        if ($i === $j || $time < self::WAIT) {
                            continue;
                        }
                        $who = $holder['url'] . "\n" . $holder['at'];
                        if (!isset($blame[$who])) {
                            $blame[$who] = ['url' => $holder['url'], 'at' => $holder['at'], 'time' => 0.0, 'waiters' => []];
                        }
                        $blame[$who]['time'] += $time;
                        // The same page can be in front of it twice
                        $times = &$blame[$who]['waiters'][$waiter['url']][$key . $i];
                        $times = ($times ?: 0) + $time;
                        unset($times);
                    }
                }
            }
            foreach ($blame as $who => $_) {
                $held = $changed = 0;
                $ends = [];
                foreach ($lines as $line) {
                    if ($line['url'] . "\n" . $line['at'] === $who) {
                        $held = max($held, $line['free'] - $line['got']);
                        $changed += $line['changed'] ? 1 : 0;
                        $ends[$line['end']] = true;
                    }
                }
                $blame[$who] += ['held' => $held, 'changed' => $changed, 'end' => count($ends) === 1 ? key($ends) : ''];
            }
            usort($blame, function ($a, $b) {
                return $b['time'] <=> $a['time'];
            });
            return $blame;
        }

        public static function time($seconds)
        {
            return $seconds < 1 ? round($seconds * 1000) . ' ms' : number_format($seconds, 1, '.', '') . ' s';
        }

        public static function main(array $args)
        {
            $log = self::log();
            $limit = null;
            for ($i = 1; $i < count($args); $i++) {
                if ($args[$i] === '--fail-above' && isset($args[$i + 1]) && is_numeric($args[$i + 1])) {
                    $limit = (float) $args[++$i];
                } elseif ($args[$i] === '--version') {
                    echo 'sessionjam ', self::VERSION, "\n";
                    return 0;
                } elseif ($args[$i] === '--clear') {
                    if (is_file($log) && !unlink($log)) {
                        return 2;
                    }
                    echo "Starts again from nothing\n";
                    return 0;
                } elseif ($args[$i][0] !== '-') {
                    $log = $args[$i];
                } else {
                    fwrite(STDERR, "php sessionjam.php [LOG] [--fail-above SECONDS] [--clear] [--version]\n");
                    return 2;
                }
            }
            if (!is_readable($log)) {
                fwrite(STDERR, "There is nothing in $log yet.\nTo measure, set this in php.ini and open some pages:\n  auto_prepend_file = " . __FILE__
                    . "\nIf you did, the web server may have a /tmp of its own. Then set the environment variable SESSIONJAM_LOG for both.\n");
                return 2;
            }
            $lines = [];
            $own = [];
            $file = fopen($log, 'r');
            while (($text = fgets($file)) !== false) {
                $line = json_decode($text, true);
                if (isset($line['own'])) {
                    $own[$line['url']] = true;
                } elseif (isset($line['key'])) {
                    $lines[] = $line;
                }
            }
            fclose($file);

            $waits = [];
            foreach ($lines as $line) {
                if ($line['got'] - $line['from'] >= self::WAIT) {
                    $waits[] = $line['got'] - $line['from'];
                }
            }
            echo count($lines), count($lines) === 1 ? ' request' : ' requests', ' with a session. ';
            echo $waits ? count($waits) . ' waited, ' . self::time(array_sum($waits)) . ' in total' : 'None had to wait', "\n";
            foreach (array_slice(self::blame($lines), 0, 10) as $b) {
                echo "\n", $b['url'], ' made others wait for ', self::time($b['time']), "\n";
                echo '  It starts the session in ', $b['at'] !== '' ? $b['at'] : 'an unknown place', "\n";
                echo '  and keeps it for up to ', self::time($b['held']), $b['end'] !== '' ? ', until ' . $b['end'] : ', until its end', "\n";
                echo $b['changed']
                    ? "  Call session_write_close() after the last change to \$_SESSION\n"
                    : "  It never changed \$_SESSION. Use session_start(['read_and_close' => true])\n";
                uasort($b['waiters'], function ($x, $y) {
                    return array_sum($y) <=> array_sum($x);
                });
                foreach (array_slice($b['waiters'], 0, 4) as $url => $times) {
                    echo '    ', $url, ' waited ', count($times) === 1 ? 'once, ' : count($times) . ' times, up to ', self::time(max($times)), "\n";
                }
            }
            if ($own) {
                echo "\nNot measured, they have a session handler of their own: ", implode(', ', array_slice(array_keys($own), 0, 5)), count($own) > 5 ? ' and ' . (count($own) - 5) . ' more' : '', "\n";
            }
            if ((filesize($log) ?: 0) > self::MAX_LOG) {
                echo "\nThe log is full. php sessionjam.php --clear starts again\n";
            }
            return $limit !== null && $waits && max($waits) > $limit ? 1 : 0;
        }
    }

    if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
        exit(SessionJam::main($argv));
    }
    SessionJam::install();
}
