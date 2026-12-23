<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
return static fn(array $terms, string $ref): bool => $ref === getenv('SP_TEST_REFERENCE')
    && $terms === ['transactionId'=>'guard','total'=>'5.00','currency'=>'USD'];
