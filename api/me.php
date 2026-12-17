<?php

require __DIR__ . '/bootstrap.php';

$user = current_user();
json_response(['user' => $user]);

