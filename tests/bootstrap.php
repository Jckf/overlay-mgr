<?php

// Deliberately not bootstrap/bootstrap.php: that installs the global exception handler
// and binds a real database connection, neither of which unit tests should have.

require __DIR__ . '/../vendor/autoload.php';

require __DIR__ . '/../helpers.php';

// Several small fixture classes share one file, so PSR-4 autoloading can't find them.
require __DIR__ . '/Fakes/Fixtures.php';
