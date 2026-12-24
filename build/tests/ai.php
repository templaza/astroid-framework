<?php

/**
 * Checks of the AI library (framework/library/astroid/Ai) that need neither Joomla nor an AI
 * provider: the catalog read from the widgets of this checkout, the validator, the composer and
 * the Claude adapter with a stand-in for the HTTP client.
 *
 * Usage: php build/tests/ai.php     (ends with status 1 when a check fails)
 */

define('_JEXEC', 1);
$repo = dirname(__DIR__, 2);
spl_autoload_register(function ($c) use ($repo) {
    if (str_starts_with($c, 'Astroid\\Ai\\')) {
        require $repo . '/framework/library/astroid/Ai/' . str_replace('\\', '/', substr($c, 11)) . '.php';
    }
});
function ini_strings($file) { $o = []; foreach (file($file) as $l) { if (preg_match('/^([A-Z0-9_]+)="(.*)"\s*$/', $l, $m)) $o[$m[1]] = $m[2]; } return $o; }
$GLOBALS['strings'] = ini_strings($repo . '/language/en-GB/en-GB.astroid.ini');
function make_catalog() {
    global $repo;
    $root = sys_get_temp_dir() . '/astroid-ai-test-' . getmypid();
    @mkdir($root . '/libraries/astroid', 0777, true);
    @symlink($repo . '/framework', $root . '/libraries/astroid/framework');
    $sources = [];
    foreach (glob($repo . '/framework/elements/*', GLOB_ONLYDIR) as $dir) {
        $t = basename($dir);
        $s = is_file("$dir/sample.json") ? json_decode(file_get_contents("$dir/sample.json"), true) : [];
        $sources[$t] = ['xml' => "$dir/$t.xml", 'sample' => $s ?: [], 'pro' => false];
    }
    return new Astroid\Ai\Catalog($sources, $root, fn($k) => $GLOBALS['strings'][$k] ?? $k);
}

use Astroid\Ai\{Generator, Provider, Validator, Schema, Prompt, AiException};
use Astroid\Ai\Provider\Claude;
$c = make_catalog();
$fake = new class implements Provider {
    public $answer; public $seen;
    public function ask(string $i, string $r, string $q, array $s): array { $this->seen = [$i, $r, $q, $s]; return ['data' => $this->answer, 'model' => 'fake', 'usage' => ['input' => 1, 'output' => 2, 'cached' => 0]]; }
};
$html = fn($v) => preg_replace('/ on\w+="[^"]*"/', '', strip_tags(preg_replace('~<script.*?</script>~s', '', $v), '<p><strong><em><ul><ol><li><a><br>'));
$g = new Generator($fake, $c, $html);
$ok = 0; $bad = 0;
function check($name, $cond) { global $ok, $bad; if ($cond) { $ok++; } else { $bad++; echo "FAIL: $name\n"; } }
$p = fn($a) => array_map(fn($k, $v) => ['name' => $k, 'value' => $v], array_keys($a), $a);

$fake->answer = ['sections' => [['name' => 'Hero <b>x</b>', 'brief' => 'Big intro'], ['name' => '', 'brief' => 'x'], 'junk']];
$o = $g->outline(' A page ', 'vi-VN');
check('outline cleaned', $o['sections'] === [['name' => 'Hero x', 'brief' => 'Big intro']]);

$fake->answer = ['title' => 'Hero', 'rows' => [
  ['columns' => [
    ['size' => 7, 'elements' => [
      ['type' => 'heading', 'params' => $p(['title' => 'Xin chào <script>alert(1)</script>', 'html_element' => 'h1', 'font_style' => '{"x":1}', 'bogus' => 'x']), 'lists' => []],
      ['type' => 'text', 'params' => $p(['content' => '<p onclick="x()">Hi</p><script>bad()</script>', 'html_element' => 'h9']), 'lists' => []],
      ['type' => 'button', 'params' => [], 'lists' => [['field' => 'buttons', 'items' => [
          ['params' => $p(['title' => 'Go', 'link' => 'javascript:alert(1)', 'button_style' => 'success', 'attribute' => 'onclick'])],
          ['params' => $p(['title' => 'More', 'link' => 'https://example.com/a?b=1'])]]], ['field' => 'nope', 'items' => []]]],
      ['type' => 'rawhtml', 'params' => $p(['html' => '<script>1</script>']), 'lists' => []],
      ['type' => 'evil', 'params' => [], 'lists' => []],
    ]],
    ['size' => 7, 'elements' => [['type' => 'image', 'params' => $p(['image' => 'http://evil/x.png', 'figure_caption' => 'Cap']), 'lists' => []]]],
  ]],
  ['columns' => [['size' => 12, 'elements' => []]]],
  ['columns' => [['size' => 4, 'elements' => [['type' => 'grid', 'params' => [], 'lists' => [['field' => 'grids', 'items' => [['params' => $p(['title' => 'A', 'fa_icon' => 'fas fa-bolt" onx="', 'description' => '<p>d</p>'])], ['params' => $p(['title' => 'B', 'fa_icon' => 'fa-solid fa-rocket'])]]]]]]]]],
]];
$r = $g->section('A page', 'Vietnamese', $o['sections'], 0);
$s = $r['section'];
$json = json_encode($s);
check('no script', stripos($json, '<script') === false && stripos($json, 'alert(1)<') === false && stripos($json, 'onclick') === false && stripos($json, 'javascript:') === false && stripos($json, 'evil') === false);
check('two rows', count($s['rows']) === 2);
check('sizes 6/6', $s['rows'][0]['cols'][0]['size']['lg'] === 6 && $s['rows'][0]['cols'][1]['size']['lg'] === 6);
check('single col -> 12', $s['rows'][1]['cols'][0]['size']['lg'] === 12);
$els = $s['rows'][0]['cols'][0]['elements'];
check('3 elements kept', count($els) === 3 && $els[0]['type'] === 'heading');
$hp = array_column($els[0]['params'], 'value', 'name');
check('heading title', $hp['title'] === 'Xin chào alert(1)' && $hp['html_element'] === 'h1' && !isset($hp['font_style']) && !isset($hp['bogus']));
$tp = array_column($els[1]['params'], 'value', 'name');
check('text', $tp['content'] === '<p>Hi</p>' && $tp['html_element'] === 'h2' && !isset($tp['heading']));
$bp = array_column($els[2]['params'], 'value', 'name');
$btn = json_decode($bp['buttons'], true);
check('buttons', count($btn) === 2 && array_column($btn[0]['params'], 'value', 'name')['link'] === '#' && array_column($btn[0]['params'], 'value', 'name')['button_style'] === 'success' && !isset(array_column($btn[0]['params'], 'value', 'name')['attribute']) && array_column($btn[1]['params'], 'value', 'name')['button_style'] === 'primary' && array_column($btn[1]['params'], 'value', 'name')['link'] === 'https://example.com/a?b=1');
$ip = array_column($s['rows'][0]['cols'][1]['elements'][0]['params'], 'value', 'name');
check('image from sample', strpos($ip['image'], 'sample-1.svg') !== false && $ip['figure_caption'] === 'Cap');
$gp = json_decode(array_column($s['rows'][1]['cols'][0]['elements'][0]['params'], 'value', 'name')['grids'], true);
$g0 = array_column($gp[0]['params'], 'value', 'name'); $g1 = array_column($gp[1]['params'], 'value', 'name');
check('grid', $g0['fa_icon'] === 'fas fa-star' && $g0['type'] === 'icon' && $g1['fa_icon'] === 'fa-solid fa-rocket' && $g0['description'] === '<p>d</p>' && !isset($g1['description']));
check('dropped counted', $r['dropped'] >= 6);
check('schema enum', $fake->seen[3]['properties']['rows']['items']['properties']['columns']['items']['properties']['elements']['items']['properties']['type']['enum'] === $c->types());
check('sizes', Validator::sizes([3,3,3]) === [4,4,4] && Validator::sizes([8,8]) === [6,6] && Validator::sizes([12,12,12,12,12]) === [3,3,2,2,2] && Validator::sizes([0]) === [12] && array_sum(Validator::sizes([5,1,1,9,2,7])) === 12);
foreach ([['rows' => []], 'x', ['rows' => [['columns' => [['size' => 12, 'elements' => [['type' => 'evil', 'params' => [], 'lists' => []]]]]]]]] as $junk) {
    $fake->answer = $junk; try { $g->section('x', 'en'); check('junk refused', false); } catch (AiException $e) { check('junk refused', $e->getMessage() === 'ASTROID_AI_ERROR_NO_SECTION'); }
}
try { $g->outline('  ', 'en'); check('empty', false); } catch (AiException $e) { check('empty', $e->getCode() === 400); }

// Claude adapter
$sent = null;
$mk = fn($status, $body) => new Claude('sk-test-KEY', 'claude-opus-5-5', 'medium', function ($url, $b, $h, $t) use ($status, $body) { $GLOBALS['sent'] = [$url, json_decode($b, true), $h]; return ['status' => $status, 'body' => is_string($body) ? $body : json_encode($body)]; });
$a = $mk(200, ['model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => '{"sections":[]}']], 'usage' => ['input_tokens' => 10, 'cache_read_input_tokens' => 90, 'output_tokens' => 5]])->ask('I', 'R', 'Q', Schema::outline());
check('claude ok', $a['data'] === ['sections' => []] && $a['usage'] === ['input' => 100, 'output' => 5, 'cached' => 90]);
$sent = $GLOBALS['sent'];
check('claude request', $sent[0] === 'https://api.anthropic.com/v1/messages' && $sent[1]['model'] === 'claude-opus-5-5' && $sent[1]['output_config']['format']['type'] === 'json_schema' && $sent[1]['system'][1]['cache_control']['type'] === 'ephemeral' && $sent[2]['x-api-key'] === 'sk-test-KEY' && $sent[2]['anthropic-version'] === '2026-10-21' && $sent[1]['fallbacks'] === 'default' && !isset($sent[1]['thinking']) && !isset($sent[1]['temperature']));
foreach ([[200, ['stop_reason' => 'refusal', 'content' => []], 'ASTROID_AI_ERROR_REFUSED', 422], [200, ['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => '{"se']]], 'ASTROID_AI_ERROR_TOO_LONG', 502], [401, ['error' => ['message' => 'invalid x-api-key sk-test-KEY']], 'ASTROID_AI_ERROR_KEY_REJECTED', 502], [429, [], 'ASTROID_AI_ERROR_RATE', 429], [500, '<html>', 'ASTROID_AI_ERROR_FAILED', 502], [200, ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'not json']]], 'ASTROID_AI_ERROR_UNREADABLE', 502]] as [$st, $body, $key, $code]) {
    try { $mk($st, $body)->ask('I', 'R', 'Q', []); check("claude $key", false); } catch (AiException $e) { check("claude $key", $e->getMessage() === $key && $e->getCode() === $code && strpos($e->detail, 'sk-test') === false); }
}
try { (new Claude('sk-test-KEY', 'm', 'low', function () { throw new Exception('curl failed sk-test-KEY'); }))->ask('I', 'R', 'Q', []); } catch (AiException $e) { check('transport', $e->getMessage() === 'ASTROID_AI_ERROR_UNREACHABLE' && $e->detail === ''); }
// The form builder: a field the AI leaves optional stays optional, and a select gets its options.
$form = $c->get('formbuilder')['lists']['form_elements']['fields'];
check('options field', ($form['field_options']['kind'] ?? '') === 'options' && $form['field_options']['columns'] === ['opt_value', 'opt_text'] && !isset($form['opt_value']) && !isset($c->get('button')['lists']['buttons']['fields']['button_attributes']));
$fake->answer = ['title' => 'Contact', 'rows' => [['columns' => [['size' => 12, 'elements' => [['type' => 'formbuilder', 'params' => [], 'lists' => [['field' => 'form_elements', 'items' => [
    ['params' => $p(['type' => 'text', 'field_label' => 'Name', 'field_name' => 'name', 'field_required' => '1'])],
    ['params' => $p(['type' => 'phone', 'field_label' => 'Phone (optional)', 'field_name' => 'phone'])],
    ['params' => $p(['type' => 'select', 'field_label' => 'Class', 'field_name' => 'class', 'field_options' => "beginner | Beginner <b>class</b>\nAdvanced\n\n | no value"])],
    ['params' => $p(['type' => 'text', 'field_label' => 'Last', 'field_name' => 'last'])],
]]]]]]]]]];
$fs = $g->section('A contact section', 'en-GB')['section'];
$fi = array_map(fn($i) => array_column($i['params'], 'value', 'name'), json_decode(array_column($fs['rows'][0]['cols'][0]['elements'][0]['params'], 'value', 'name')['form_elements'], true));
$fo = array_map(fn($i) => array_column($i['params'], 'value', 'name'), json_decode($fi[2]['field_options'], true));
check('form required', $fi[0]['field_required'] === '1' && $fi[1]['field_required'] === '0' && $fi[3]['field_required'] === '0' && $fi[1]['column_lg'] === '2');
check('form options', $fo === [['opt_value' => 'beginner', 'opt_text' => 'Beginner class'], ['opt_value' => 'Advanced', 'opt_text' => 'Advanced']] && !isset($fi[0]['field_options']));
// The adapter of OpenAI, with a stand-in for the HTTP client.
$mo = fn($status, $body) => new Astroid\Ai\Provider\OpenAi('sk-test-KEY', '', 'high', function ($url, $b, $h, $t) use ($status, $body) { $GLOBALS['sent'] = [$url, json_decode($b, true), $h]; return ['status' => $status, 'body' => is_string($body) ? $body : json_encode($body)]; });
$msg = fn($parts) => ['status' => 'completed', 'model' => 'gpt-x', 'output' => [['type' => 'reasoning'], ['type' => 'message', 'content' => $parts]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 7, 'input_tokens_details' => ['cached_tokens' => 80]]];
$r = $mo(200, $msg([['type' => 'output_text', 'text' => '{"a":1}']]))->ask('I', 'R', 'Q', ['type' => 'object']);
$sent = $GLOBALS['sent'];
check('openai request', $sent[0] === 'https://api.openai.com/v1/responses' && $sent[1]['model'] === 'gpt-6.3-astra' && $sent[1]['text']['format'] === ['type' => 'json_schema', 'name' => 'astroid_answer', 'schema' => ['type' => 'object'], 'strict' => true] && $sent[1]['reasoning'] === ['effort' => 'high'] && $sent[1]['store'] === false && $sent[1]['input'][0] === ['role' => 'system', 'content' => "I\n\nR"] && $sent[1]['input'][1] === ['role' => 'user', 'content' => 'Q'] && $sent[2]['Authorization'] === 'Bearer sk-test-KEY');
check('openai answer', $r['data'] === ['a' => 1] && $r['model'] === 'gpt-x' && $r['usage'] === ['input' => 100, 'output' => 7, 'cached' => 80]);
foreach ([[200, $msg([['type' => 'refusal', 'refusal' => 'no']]), 'ASTROID_AI_ERROR_REFUSED', 422], [200, ['status' => 'incomplete', 'incomplete_details' => ['reason' => 'max_output_tokens'], 'output' => []], 'ASTROID_AI_ERROR_TOO_LONG', 502], [401, ['error' => ['message' => 'Incorrect API key provided: sk-test-KEY']], 'ASTROID_AI_ERROR_KEY_REJECTED', 502], [429, ['error' => ['code' => 'rate_limit_exceeded', 'message' => 'slow down']], 'ASTROID_AI_ERROR_RATE', 429], [429, ['error' => ['code' => 'insufficient_quota', 'message' => 'You exceeded your current quota']], 'ASTROID_AI_ERROR_REQUEST', 429], [404, ['error' => ['message' => 'The model does not exist']], 'ASTROID_AI_ERROR_MODEL', 502], [200, $msg([['type' => 'output_text', 'text' => 'not json']]), 'ASTROID_AI_ERROR_UNREADABLE', 502]] as [$st, $body, $key, $code]) {
    try { $mo($st, $body)->ask('I', 'R', 'Q', []); check("openai $key", false); } catch (AiException $e) { check("openai $key", $e->getMessage() === $key && $e->getCode() === $code && strpos($e->detail, 'sk-test') === false); }
}
// The models of OpenAI that are gone hand over to the ones it names; the others stay as they are.
foreach (['gpt-5' => 'gpt-6.2-sol', 'gpt-5-2025-08-07' => 'gpt-6.2-sol', 'GPT-5-mini' => 'gpt-6.1-terra', 'gpt-5-nano-2025-08-07' => 'gpt-6-luna', 'gpt-5-pro' => 'gpt-6.2-sol', 'o3' => 'gpt-6.2-sol', 'gpt-5.1' => 'gpt-5.1', 'gpt-5.1-2025-11-13' => 'gpt-5.1-2025-11-13', 'gpt-6-luna' => 'gpt-6-luna'] as $set => $used) {
    (new Astroid\Ai\Provider\OpenAi('k', $set, 'low', function ($url, $b) use ($msg) { $GLOBALS['sent'] = json_decode($b, true); return ['status' => 200, 'body' => json_encode($msg([['type' => 'output_text', 'text' => '{}']]))]; }))->ask('I', 'R', 'Q', []);
    check("openai model $set", $GLOBALS['sent']['model'] === $used);
}
try { $mo(400, ['error' => ['code' => 'model_not_found', 'message' => 'gone']])->ask('I', 'R', 'Q', []); check('openai model gone', false); } catch (AiException $e) { check('openai model gone', $e->getMessage() === 'ASTROID_AI_ERROR_MODEL' && $e->detail === 'gone'); }
// The adapter of DeepSeek: JSON mode, with the schema in the request.
$ds = fn($status, $body, $effort = 'medium') => new Astroid\Ai\Provider\DeepSeek('sk-test-KEY', '', $effort, function ($url, $b, $h, $t) use ($status, $body) { $GLOBALS['sent'] = [$url, json_decode($b, true), $h]; return ['status' => $status, 'body' => is_string($body) ? $body : "\n\n" . json_encode($body)]; });
$dm = fn($text, $finish = 'stop') => ['model' => 'deepseek-flash', 'choices' => [['index' => 0, 'finish_reason' => $finish, 'message' => ['role' => 'assistant', 'reasoning_content' => 'hm', 'content' => $text]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 7, 'prompt_tokens_details' => ['cached_tokens' => 80]]];
$r = $ds(200, $dm('{"sections":[]}'))->ask('I', 'R', 'Q', Schema::outline());
$sent = $GLOBALS['sent'];
check('deepseek request', $sent[0] === 'https://api.deepseek.com/chat/completions' && $sent[1]['model'] === 'deepseek-flash' && $sent[1]['response_format'] === ['type' => 'json_object'] && $sent[1]['reasoning_effort'] === 'high' && $sent[1]['messages'][0] === ['role' => 'system', 'content' => "I\n\nR"] && $sent[2]['Authorization'] === 'Bearer sk-test-KEY');
check('deepseek schema', str_starts_with($sent[1]['messages'][1]['content'], "Q\n\n") && str_contains($sent[1]['messages'][1]['content'], json_encode(Schema::outline(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) && str_ends_with($sent[1]['messages'][1]['content'], '{"sections":[{"name":"…","brief":"…"}]}'));
check('deepseek answer', $r['data'] === ['sections' => []] && $r['model'] === 'deepseek-flash' && $r['usage'] === ['input' => 100, 'output' => 7, 'cached' => 80]);
$ds(200, $dm('{}'), 'low')->ask('I', 'R', 'Q', []);
check('deepseek low', $GLOBALS['sent'][1]['reasoning_effort'] === 'low');
foreach ([[200, $dm('{"se', 'length'), 'ASTROID_AI_ERROR_TOO_LONG', 502], [200, $dm('', 'content_filter'), 'ASTROID_AI_ERROR_REFUSED', 422], [200, $dm('', 'insufficient_system_resource'), 'ASTROID_AI_ERROR_OVERLOADED', 429], [200, $dm('   '), 'ASTROID_AI_ERROR_UNREADABLE', 502], [200, ['choices' => []], 'ASTROID_AI_ERROR_UNREADABLE', 502], [401, ['error' => ['message' => 'Your api key: sk-test-KEY is invalid']], 'ASTROID_AI_ERROR_KEY_REJECTED', 502], [402, ['error' => ['message' => 'Insufficient Balance']], 'ASTROID_AI_ERROR_REQUEST', 502], [429, [], 'ASTROID_AI_ERROR_RATE', 429], [503, [], 'ASTROID_AI_ERROR_OVERLOADED', 429]] as [$st, $body, $key, $code]) {
    try { $ds($st, $body)->ask('I', 'R', 'Q', []); check("deepseek $st $key", false); } catch (AiException $e) { check("deepseek $st $key", $e->getMessage() === $key && $e->getCode() === $code && strpos($e->detail, 'sk-test') === false); }
}
// The texts of one widget, for the actions a plugin adds, and the changes an answer makes.
$el = ['type' => 'button', 'params' => [['name' => 'button_size', 'value' => 'lg'], ['name' => 'buttons', 'value' => json_encode([
    ['id' => 'a', 'params' => [['name' => 'title', 'value' => 'Buy now'], ['name' => 'link', 'value' => '/buy'], ['name' => 'button_style', 'value' => 'primary']]],
    ['id' => 'b', 'params' => [['name' => 'link', 'value' => '/more']]],
    ['id' => 'c', 'params' => [['name' => 'title', 'value' => 'Read more']]],
])]]];
$tx = Astroid\Ai\Content::texts($c, $el);
check('texts of lists', $tx['type'] === 'button' && $tx['params'] === [] && $tx['lists'] === [['field' => 'buttons', 'items' => [['params' => $p(['title' => 'Buy now'])], ['params' => []], ['params' => $p(['title' => 'Read more'])]]]]);
check('no texts', Astroid\Ai\Content::texts($c, ['type' => 'button', 'params' => [['name' => 'button_size', 'value' => 'lg']]]) === null && Astroid\Ai\Content::texts($c, ['type' => 'evil', 'params' => []]) === null);
$v = new Validator($c, fn($h) => strip_tags($h, '<p><strong>'));
$an = $v->content(['type' => 'button', 'params' => $p(['button_size' => 'sm', 'bogus' => 'x']), 'lists' => [['field' => 'buttons', 'items' => [['params' => $p(['title' => 'Order <b>today</b>', 'link' => 'https://evil.example'])], ['params' => $p(['title' => 'New text'])], ['params' => $p(['title' => 'Read more'])], ['params' => $p(['title' => 'A fourth'])]]], ['field' => 'nope', 'items' => []]]], 'button');
$pt = Astroid\Ai\Content::patch($tx, $an);
check('patch of lists', $pt === ['params' => [], 'lists' => ['buttons' => [['title' => 'Order today'], [], []]]]);
$hx = Astroid\Ai\Content::texts($c, ['type' => 'heading', 'params' => $p(['title' => 'Old title', 'html_element' => 'h2'])]);
check('texts of params', $hx === ['type' => 'heading', 'params' => $p(['title' => 'Old title']), 'lists' => []]);
check('patch of params', Astroid\Ai\Content::patch($hx, $v->content(['type' => 'heading', 'params' => $p(['title' => 'New title', 'html_element' => 'h1']), 'lists' => []], 'heading')) === ['params' => ['title' => 'New title'], 'lists' => []]);
check('patch keeps', Astroid\Ai\Content::patch($hx, $v->content(['type' => 'heading', 'params' => $p(['title' => '']), 'lists' => []], 'heading')) === ['params' => [], 'lists' => []]);
try { $v->content('x', 'heading'); check('content junk', false); } catch (AiException $e) { check('content junk', $e->getMessage() === 'ASTROID_AI_ERROR_UNREADABLE'); }
check('element schema', Schema::element(['heading'])['properties']['type']['enum'] === ['heading'] && Schema::element(['heading'])['additionalProperties'] === false);
// What a plugin says about the owner goes at the end of the request, and nothing when it says nothing.
check('about', Astroid\Ai\Prompt::about(" \n") === '' && str_ends_with(Astroid\Ai\Prompt::about("- Name: Lotus Yoga"), "\n- Name: Lotus Yoga"));
$fake->answer = ['sections' => [['name' => 'Hero', 'brief' => 'b']]];
(new Generator($fake, $c, fn($h) => $h, '- Name: Lotus Yoga'))->outline('A page', 'en-GB');
check('about in request', str_contains($fake->seen[2], 'About the owner of the site') && str_ends_with($fake->seen[2], '- Name: Lotus Yoga'));
$g->outline('A page', 'en-GB');
check('no about', !str_contains($fake->seen[2], 'About the owner'));
echo "$ok passed, $bad failed\n";
exit($bad > 0 ? 1 : 0);
