<?php
session_start(['read_and_close' => true]);
echo $_SESSION['user'];
