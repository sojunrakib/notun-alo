<?php

/** Validate untrusted JSON before converting fields or saving chat history. */
function parseChatbotRequest(string $raw): array {
    $input = json_decode($raw, true);
    if (!is_array($input) || !is_string($input['message'] ?? null)
        || (isset($input['session_id']) && !is_string($input['session_id']))) {
        throw new InvalidArgumentException('Invalid request.');
    }

    $history = null;
    if (is_array($input['history'] ?? null)) {
        $history = [];
        foreach (array_slice($input['history'], -8) as $entry) {
            if (!is_array($entry) || !in_array($entry['role'] ?? null, ['user', 'assistant'], true)
                || !is_string($entry['content'] ?? null)) continue;
            $history[] = ['role' => $entry['role'], 'content' => mb_substr($entry['content'], 0, 3000)];
        }
    }
    $sessionId = trim($input['session_id'] ?? 'main');
    if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $sessionId)) $sessionId = 'main';

    $mode = $input['assistant_mode'] ?? (($sessionId === 'main' || str_starts_with($sessionId, 'conv_')) ? 'general' : 'platform');
    if (!is_string($mode) || !in_array($mode, ['general', 'platform'], true)) {
        throw new InvalidArgumentException('Invalid assistant mode.');
    }
    return ['message' => trim($input['message']), 'history' => $history, 'session_id' => $sessionId, 'assistant_mode' => $mode];
}
