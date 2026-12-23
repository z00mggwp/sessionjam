<?php
// The pages of a small shop. Every page sleeps where a real one would work
$page = explode('?', $_SERVER['REQUEST_URI'])[0];
require __DIR__ . (preg_match('~^/order/\d+$~', $page) ? '/order.php' : $page . '.php');
