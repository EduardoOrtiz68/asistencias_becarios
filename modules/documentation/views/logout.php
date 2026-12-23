<?php
require_once __DIR__ . '/../bootstrap.php';
unset($_SESSION['documentation_access_id'], $_SESSION['documentation_primary_admin_id']);
header('Location: login.php'); exit;
