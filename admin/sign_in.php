<?php
// Dedicated entry point; authorization is verified by login.php and auth.php.
header('Location: ../login.php?as=admin', true, 302);
exit;
