<?php
session_start();
$_SESSION['last'] = 'fixed';
session_write_close();
usleep(1000000);
echo 'ordered';
