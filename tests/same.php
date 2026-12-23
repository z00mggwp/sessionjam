<?php
// Does all kinds of things with sessions and prints what happens. With and without sessionjam it has to print the same
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
ini_set('session.save_path', $argv[1]);
ob_start();
set_error_handler(function ($n, $text) { echo "error: $text\n"; return true; });
function show($what) { echo $what, ' ', session_status(), ' ', json_encode($_SESSION ?? null), "\n"; }

session_id('first'); show('start ' . var_export(session_start(), true));
$_SESSION['a'] = 1; session_write_close(); show('closed');
session_start(); show('again'); $_SESSION['a'] = 2; session_abort(); session_start(); show('aborted');
$_SESSION['a'] = 3; session_reset(); show('reset');
$_SESSION['b'] = ['x' => 1.5, 'y' => null]; session_write_close();
session_start(['read_and_close' => true]); show('read and close');
session_id('first'); session_start(); session_regenerate_id(true); echo strlen(session_id()) > 20 ? "new id\n" : "same id\n"; $id = session_id(); show('regenerated'); session_write_close();
session_id('first'); session_start(); show('the old one is gone'); session_destroy(); show('destroyed');
session_id($id); session_start(); show('the new one'); echo session_encode(), "\n"; session_unset(); session_write_close();
echo file_get_contents("$argv[1]/sess_$id") === '' ? "empty\n" : "not empty\n";
ini_set('session.use_strict_mode', '1'); session_id('invented'); session_start(); echo session_id() === 'invented' ? "took it\n" : "did not take it\n"; session_destroy();
session_id($id); session_start(); echo session_id() === $id ? "kept the real one\n" : "lost the real one\n"; session_regenerate_id(); echo session_id() === $id ? "same\n" : "another\n"; session_write_close();
ini_set('session.use_strict_mode', '0');
session_id('late'); session_start(); $_SESSION['n'] = 1;
echo session_start() ? "yes\n" : "no\n";
session_write_close();
// Files in folders, as Debian and big sites have them
mkdir("$argv[1]/f"); mkdir("$argv[1]/f/o"); ini_set('session.save_path', "2;0600;$argv[1]"); ini_set('session.use_strict_mode', '1');
touch("$argv[1]/f/o/sess_folder"); session_id('folder'); session_start(); echo session_id(), "\n"; session_abort();
ini_set('session.use_strict_mode', '0'); ini_set('session.save_path', $argv[1]); session_id('late'); session_start();
// A change in a shutdown function has to be saved
register_shutdown_function(function () { $_SESSION['n'] = 'from the end'; });
