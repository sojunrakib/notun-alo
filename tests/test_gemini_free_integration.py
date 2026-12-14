"""Exercise actual generation code with mocked transport, without models or API keys."""
import ast
import logging
import os
import re
from pathlib import Path
from unittest.mock import Mock, patch

import pytest
import requests

ROOT = Path(__file__).resolve().parents[1]
source = ast.parse((ROOT / 'rag_pipeline.py').read_text())
function = next(node for node in source.body if isinstance(node, ast.FunctionDef) and node.name == 'generate_answer')
scope = {'os': os, 're': re, 'requests': requests, 'logger': logging.getLogger('test'),
         'List': list, 'Dict': dict, 'is_greeting': lambda q: False,
         'UNKNOWN_ANSWER_BN': 'unknown-bn', 'UNKNOWN_ANSWER_EN': 'unknown-en',
         'build_prompt': lambda *args: 'document context', 'fallback_answer': lambda *args: 'local answer'}
exec(compile(ast.Module(body=[function], type_ignores=[]), 'rag_pipeline.py', 'exec'), scope)
generate = scope['generate_answer']


def test_new_model_payload_and_visible_answer():
    response = Mock(status_code=200)
    response.json.return_value = {'candidates': [{'content': {'parts': [
        {'text': 'private reasoning', 'thought': True}, {'text': 'বাংলা answer'}]}}]}
    with patch.dict(os.environ, {'GEMINI_API_KEY': 'test-only-key', 'GEMINI_MODEL': ''}), patch.object(requests, 'post', return_value=response) as post:
        assert generate('recycle?', [{'text': 'context'}], 'bn') == 'বাংলা answer'
        assert '/gemini-3.8-flash:generateContent' in post.call_args.args[0]
        payload = post.call_args.kwargs['json']
        assert 'tools' not in payload
        assert payload['generationConfig']['thinkingConfig']['thinkingLevel'] == 'low'
        assert post.call_count == 1


@pytest.mark.parametrize('status', [400, 403, 404, 429, 500])
def test_failures_remain_local(status):
    with patch.dict(os.environ, {'GEMINI_API_KEY': 'test-only-key'}), patch.object(requests, 'post', return_value=Mock(status_code=status)) as post:
        assert generate('recycle?', [{'text': 'context'}], 'en') == 'local answer'
        assert post.call_count == (1 if status == 403 else 2)


def test_timeout_remains_local():
    with patch.dict(os.environ, {'GEMINI_API_KEY': 'test-only-key'}), patch.object(requests, 'post', side_effect=requests.Timeout):
        assert generate('recycle?', [{'text': 'context'}], 'en') == 'local answer'


@pytest.mark.parametrize('key', ['', 'your_gemini_api_key_here'])
def test_missing_key_makes_no_request(key):
    with patch.dict(os.environ, {'GEMINI_API_KEY': key}), patch.object(requests, 'post') as post:
        assert generate('recycle?', [{'text': 'context'}], 'en') == 'local answer'
        post.assert_not_called()


def test_primary_timeout_uses_free_alternate():
    response = Mock(status_code=200)
    response.json.return_value = {'candidates': [{'content': {'parts': [{'text': 'alternate answer'}]}}]}
    with patch.dict(os.environ, {'GEMINI_API_KEY': 'test-only-key', 'GEMINI_MODEL': 'gemini-3.8-flash'}), patch.object(requests, 'post', side_effect=[requests.Timeout, response]) as post:
        assert generate('recycle?', [{'text': 'context'}], 'en') == 'alternate answer'
        assert post.call_count == 2
        assert '/gemini-3.5-flash-lite:generateContent' in post.call_args.args[0]
        assert 'tools' not in post.call_args.kwargs['json']
        assert 'thinkingConfig' not in post.call_args.kwargs['json']['generationConfig']


def test_empty_primary_answer_uses_alternate():
    empty = Mock(status_code=200)
    empty.json.return_value = {'candidates': []}
    good = Mock(status_code=200)
    good.json.return_value = {'candidates': [{'content': {'parts': [{'text': 'usable answer'}]}}]}
    with patch.dict(os.environ, {'GEMINI_API_KEY': 'test-only-key', 'GEMINI_MODEL': 'gemini-3.8-flash'}), patch.object(requests, 'post', side_effect=[empty, good]):
        assert generate('recycle?', [{'text': 'context'}], 'en') == 'usable answer'
