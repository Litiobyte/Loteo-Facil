<?php

return [
    'rate_per_minute' => (int) env('COMMUNICATIONS_RATE_PER_MINUTE', 30),
    'retention_days' => (int) env('COMMUNICATIONS_RETENTION_DAYS', 365),
];
