<?php

// Run with: php tests/rules.php /path/to/roundcubemail
if ($argc !== 2 || !is_file($argv[1] . '/program/include/iniset.php')) {
    fwrite(STDERR, "Usage: php tests/rules.php /path/to/roundcubemail\n");
    exit(1);
}

define('INSTALL_PATH', rtrim($argv[1], '/') . '/');
require INSTALL_PATH . 'program/include/iniset.php';
require dirname(__DIR__) . '/message_highlight.php';

$rcmail = rcmail::get_instance();
$reflection = new ReflectionClass('message_highlight');
$plugin = $reflection->newInstanceWithoutConstructor();
$reflection->getProperty('home')->setValue($plugin, dirname(__DIR__));
$reflection->getProperty('rc')->setValue($plugin, $rcmail);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
}, E_WARNING | E_NOTICE | E_DEPRECATED);

function check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$existing = [['header' => 'subject', 'input' => 'Existing', 'color' => '#abc']];
$args = ['section' => 'mh_preferences', 'prefs' => ['message_highlight' => $existing]];
$valid = ['_mh_header' => ['subject'], '_mh_input' => ['Привет'], '_mh_color' => ['#123456']];

$invalid = [
    array_replace($valid, ['_mh_header' => 'subject']),
    array_diff_key($valid, ['_mh_input' => true]),
    array_replace($valid, ['_mh_input' => [1 => 'Привет']]),
    array_replace($valid, ['_mh_input' => [['Привет']]]),
    ['_mh_header' => ['subject', 'subject'], '_mh_input' => ['Valid', 'Привет'], '_mh_color' => ['#abc', '#12']],
];
foreach (["\xff", "\xc3", "\xc0\xaf", "\xed\xa0\x80", "\xe2\x28\xa1", "\xf4\x90\x80\x80"] as $bytes) {
    $invalid[] = array_replace($valid, ['_mh_input' => [$bytes]]);
}
foreach ($invalid as $_POST) {
    $result = $plugin->mh_save($args);
    check(!empty($result['abort']) && $result['result'] === false, 'Invalid save must abort');
    check($result['prefs'] === $args['prefs'], 'Invalid save must preserve rules');
}

foreach ([[], ['_mh_header' => [], '_mh_input' => [], '_mh_color' => []],
    array_replace($valid, ['_mh_input' => ['']])] as $_POST) {
    check($plugin->mh_save($args)['prefs']['message_highlight'] === [], 'Intentional clear must save []');
}

$texts = [
    ['Привет', 'ПРИВЕТ'], ['café naïve', 'CAFÉ NAÏVE'],
    ['Ελληνικά', 'ΕΛΛΗΝΙΚΆ'], ['مرحبا', 'مرحبا'], ['通知', '通知'], ['日本語', '日本語'],
    ['📬 Invoice € — № 42', '📬 INVOICE € — № 42'],
    ['Team <team@example.test>', 'TEAM <TEAM@EXAMPLE.TEST>'],
    ['R&D "quote" \'apostrophe\' + % # / \\ [x] (y) <script>alert(1)</script>',
     'R&D "quote" \'apostrophe\' + % # / \\ [x] (y) <script>alert(1)</script>'],
    ['0', 'Invoice 0'],
];
foreach (['subject', 'from', 'to', 'cc'] as $header) {
    foreach ($texts as [$input, $matching]) {
        $_POST = ['_mh_header' => [$header], '_mh_input' => [$input], '_mh_color' => ['#123456']];
        $rules = $plugin->mh_save($args)['prefs']['message_highlight'];
        check($rules[0]['input'] === $input, 'Text changed during saving');
        $rcmail->config->set('message_highlight', $rules);
        $rcmail->config->set('message_highlight_default', []);
        $message = new rcube_message_header();
        $message->$header = '=?UTF-8?B?' . base64_encode($matching) . '?=';
        $plugin->mh_highlight(['messages' => [$message]]);
        check(($message->list_flags['extra_flags']['plugin_mh_color'] ?? null) === '#123456',
            "Matching failed for $header and $input");
        $message = new rcube_message_header();
        $message->$header = 'Unrelated control';
        $plugin->mh_highlight(['messages' => [$message]]);
        check(empty($message->list_flags['extra_flags']['plugin_mh_color']), 'Control unexpectedly matched');
    }
}
echo "Rule saving and Unicode matching checks passed.\n";
