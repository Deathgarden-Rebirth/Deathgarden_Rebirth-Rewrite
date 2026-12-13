<?php

return [
    // Days the chat of a match is kept in match_chat_messages (pruned by the daily model:prune).
    'match_chat_retention_days' => (int) env('MATCH_CHAT_RETENTION_DAYS', 90),
];
