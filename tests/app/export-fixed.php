<?php
session_start(['read_and_close' => true]);
$user = $_SESSION['user'];
usleep(1500000);
echo "export for $user";
