<?php
session_start();
$user = $_SESSION['user'];
usleep(1500000);
echo "export for $user";
