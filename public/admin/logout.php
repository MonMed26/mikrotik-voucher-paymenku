<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

use App\Auth;
use App\Helpers;

Auth::start();
Auth::logout();
Helpers::redirect(Helpers::url('/admin/login.php'));
