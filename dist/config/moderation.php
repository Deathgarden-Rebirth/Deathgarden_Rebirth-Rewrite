<?php

return [
    // Days the chat of a match is kept in match_chat_messages (pruned by the daily model:prune).
    'match_chat_retention_days' => (int) env('MATCH_CHAT_RETENTION_DAYS', 90),

    // Experiment: answer every game request of a banned player (except login and ban status) with this status,
    // so running games notice a ban within ~30 seconds (richPresence heartbeat). 401 or 403.
    'reject_banned_players' => (bool) env('REJECT_BANNED_PLAYERS', true),
    // 451 is what the patched game client (patch_kickbanned.py) reacts to with an immediate disconnect.
    'reject_banned_status' => (int) env('REJECT_BANNED_STATUS', 451),

    // check/chat answer for messages of muted players. The patched game client blocks "muted" and shows the
    // sender a mute notice; unpatched hosts only block "false", so switch to false if old clients are a problem.
    'muted_response' => env('CHAT_MUTED_RESPONSE', 'muted'),

    // Inbox tag of the moderation messages.
    'inbox_tag' => 'Moderation',

    // Chat filter summaries are sent this many minutes after the last chat message of a match
    // when the match end was missed (crashed host).
    'summary_delay_minutes' => (int) env('CHAT_FILTER_SUMMARY_DELAY_MINUTES', 60),
];
