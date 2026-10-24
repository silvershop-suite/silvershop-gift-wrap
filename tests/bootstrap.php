<?php

// The global Page / PageController that silvershop/core expects (CheckoutPage / Product extend them) are provided
// as a *scanned* stub class in tests/php/Stub/ so the SilverStripe class manifest records their ancestry. This
// bootstrap only needs to hand off to the framework's test bootstrap.
require_once dirname(__DIR__) . '/vendor/silverstripe/framework/tests/bootstrap.php';
