<?php
session_name('wa_dashboard');
session_start();
session_destroy();
header('Location: login.php');
exit;
