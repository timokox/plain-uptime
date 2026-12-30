<?php

declare(strict_types=1);

// Expects $token, which is shared with all templates once somebody is logged in.
?>
<input type="hidden" name="<?= e($tokenField) ?>" value="<?= e($token) ?>">
