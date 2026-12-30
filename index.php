<?php

declare(strict_types=1);

// Only reached when the whole project folder is the web root and mod_rewrite is missing.
header('Location: public/');
