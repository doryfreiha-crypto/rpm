<?php
require_once __DIR__ . '/../includes/bootstrap.php';
AuthService::logout();
redirect('/public/login.php');
