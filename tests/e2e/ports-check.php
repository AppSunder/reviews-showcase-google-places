<?php
// After the browser picked another design and saved: what the widget does, as opposed to how it looks, must be unchanged.
$options = json_decode(get_post((int) $args[0])->post_content, true)['options'];
$wrong = array();
foreach (array('reviews_limit' => '2', 'nofollow_link' => false, 'open_link' => false, 'short_last_name' => true, 'aria_label' => 'Kept label') as $key => $want) {
    if (!array_key_exists($key, $options) || $options[$key] !== $want) $wrong[] = $key . ' is ' . wp_json_encode($options[$key] ?? null) . ', was ' . wp_json_encode($want);
}
if (empty($options['theme'])) $wrong[] = 'no design was picked, so this proves nothing';
if ($wrong) {
    echo "FAIL settings after a change of design\n  " . implode("\n  ", $wrong) . "\n";
    exit(1);
}
echo "PASS settings survive a change of design\n";
