<?php
session_start();
$_SESSION['last'] = $_SERVER['REQUEST_URI'];
usleep(1000000);
echo 'ordered';
