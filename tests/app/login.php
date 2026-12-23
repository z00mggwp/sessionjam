<?php
session_start();
$_SESSION['user'] = 'mia';
echo session_id();
