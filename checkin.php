<?php
// Legacy file redirect
$token = filter_input(INPUT_GET, 'token');
if ($token) {
    header("Location: guest_register.php?token=$token");
} else {
    header("Location: index.php");
}
exit();