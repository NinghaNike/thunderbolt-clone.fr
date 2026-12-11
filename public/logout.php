<?php
session_start();
session_unset();
session_destroy();

// Redirect to your homepage (or login page)
header('Location: index.html');
exit;
