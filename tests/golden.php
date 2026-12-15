<?php
// Golden-output check for the markup the plugin prints to visitors.
//   php tests/golden.php          compare with tests/golden/*.html
//   php tests/golden.php --write  rewrite them (do this only for a change meant to alter the markup)
// The sample data is fixed and includes markup characters in names and text, so an escaping change that alters normal output
// or fails to escape shows up as a diff.

require __DIR__ . '/bootstrap.php';

// WordPress functions the view calls, as plain as WordPress does them for the cases used here.
if (!function_exists('esc_attr')) {
    function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
    function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
    function esc_url($s) { return filter_var($s, FILTER_VALIDATE_URL) || strpos((string) $s, '/') === 0 || strpos((string) $s, '#') === 0 ? htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8') : ''; }
    function esc_url_raw($s) { return (string) $s; }
    // Same steps as WordPress esc_js(): escape for an inline JavaScript string inside an HTML attribute.
    function esc_js($s) {
        $s = htmlspecialchars((string) $s, ENT_COMPAT, 'UTF-8');
        $s = preg_replace('/&#(x)?0*(?(1)27|39);?/i', "'", stripslashes($s));
        return str_replace("\n", '\\n', addslashes(str_replace("\r", '', $s)));
    }
    function esc_textarea($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
    function esc_html__($s, $d = '') { return esc_html($s); }
    function esc_attr__($s, $d = '') { return esc_attr($s); }
    function esc_html_e($s, $d = '') { echo esc_html($s); }
    function esc_attr_e($s, $d = '') { echo esc_attr($s); }
    function _x($s, $c, $d = '') { return $s; }
    function number_format_i18n($n, $dec = 0) { return number_format((float) $n, $dec); }
    function get_locale() { return 'en_US'; }
    function is_rtl() { return false; }
    function wp_kses_post($s) { return $s; }
    function wp_strip_all_tags($s) { return strip_tags((string) $s); }
    function sanitize_text_field($s) { return trim(strip_tags((string) $s)); }
    function sanitize_key($s) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $s)); }
    function apply_filters($tag, $value) { return $value; }
    function do_action($tag) {}
    function current_time($t) { return 1790000000; }
    function time_stub() { return 1790000000; }
    function wp_get_attachment_url($id) { return ''; }
    function get_bloginfo($k) { return 'Test'; }
    function human_time_diff($from, $to = 0) { return round(abs(($to ?: 1790000000) - $from) / 86400) . ' days'; }
    function wp_date($f, $t = null) { return gmdate($f, $t ?: 1790000000); }
    function date_i18n($f, $t = false) { return gmdate($f, $t ?: 1790000000); }
    function is_admin() { return false; }
    function admin_url() { $a = func_get_args(); return isset($a[0]) ? $a[0] : ''; }
    function esc_html_x($s, $c, $d = '') { return esc_html($s); }
    function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
    function add_query_arg() { $a = func_get_args(); return is_array($a[0]) ? ($a[1] . '?' . http_build_query($a[0])) : ($a[2] . '?' . $a[0] . '=' . $a[1]); }
}

use RSGP\Includes\View;
use RSGP\Includes\Core\Core;

$biz = array((object) array('id' => 'ChIJtest', 'name' => 'Tom & Jerry\'s <Cafe> "Best"', 'url' => 'https://maps.google.com/?cid=1&x=<y>', 'photo' => 'https://example.com/p.jpg?a=1&b=2',
    'address' => '1 Main St', 'rating' => '4.8', 'review_count' => 1284, 'provider' => 'google'));

function review($id, $rating, $name, $text, $extra = array()) {
    return (object) array_merge(array('id' => $id, 'rating' => $rating, 'author_name' => $name, 'author_url' => 'https://maps.google.com/contrib/' . $id . '?a=1&b=2',
        'profile_photo_url' => 'https://lh3.googleusercontent.com/a/x=s120-c', 'text' => $text, 'time' => 1789000000 - $id * 86400, 'language' => 'en', 'hide' => '',
        'provider' => 'google', 'reply' => null, 'media' => null), $extra);
}
$reviews = array(
    review(1, 5, 'Emma <b>Johnson</b>', 'Friendly staff & really quick service. "Best" place; <script>alert(1)</script> not in text.'),
    review(2, 4, 'Liam O\'Carter', "Line one\nLine two with a very long text that keeps going and going so the read more link has something to cut, " . str_repeat('word ', 60)),
    review(3, 5, 'Sofia Martinez', 'Great value.', array('reply' => 'Thank you <Sofia> & team!')),
    review(4, 3, 'Noah Williams', 'Okay.'),
    review(5, 5, '', 'Anonymous reviewer text.'),
);

$base = Core::get_default_options();
$variants = array(
    'slider'         => array('view_mode' => 'slider'),
    'slider-dark'    => array('view_mode' => 'slider', 'dark_theme' => true),
    'grid'           => array('view_mode' => 'grid', 'pagination' => 2),
    'list'           => array('view_mode' => 'list', 'pagination' => 3),
    'rating'         => array('view_mode' => 'rating'),
    'badge'          => array('view_mode' => 'badge', 'badge_style' => 'live'),
    'slider-anon'    => array('view_mode' => 'slider', 'anonym_avatar' => true, 'short_last_name' => true),
    'slider-admin'   => array('view_mode' => 'slider', '__admin' => true),
);

$write = in_array('--write', $argv, true);
$dir = __DIR__ . '/golden';
$failed = 0;
foreach ($variants as $name => $set) {
    $options = (object) array_merge($base, $set);
    $admin = !empty($set['__admin']);
    unset($options->__admin);
    mt_srand(42); // the live badge shuffles its phrases; a fixed seed keeps the output the same
    // PHP notices carry the line number of the code, which moves with every edit: keep the message, drop the place.
    $notes = array();
    set_error_handler(function ($no, $msg) use (&$notes) { $notes[] = $msg; return true; });
    $view = new View();
    ob_start();
    try {
        $html = $view->render('t-' . $name, $biz, $reviews, $options, $admin);
        $html = ob_get_clean() . $html;
    } catch (Throwable $e) {
        ob_end_clean();
        $html = 'EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    }
    restore_error_handler();
    $html = preg_replace('/>\s+</', ">\n<", trim($html)) . "\n" . ($notes ? '<!-- notices: ' . implode(' | ', array_unique($notes)) . " -->\n" : '');
    $file = "$dir/$name.html";
    if ($write) {
        if (file_put_contents($file, $html) === false) {
            echo "FAIL golden $name: the snapshot could not be written\n";
            $failed++;
            continue;
        }
        echo "wrote $name (" . strlen($html) . " bytes)\n";
        continue;
    }
    $want = is_file($file) ? file_get_contents($file) : null;
    if ($want === $html) {
        echo "PASS golden $name\n";
    } else {
        $failed++;
        echo "FAIL golden $name\n";
        $a = explode("\n", (string) $want); $b = explode("\n", $html);
        for ($i = 0, $n = max(count($a), count($b)), $shown = 0; $i < $n && $shown < 3; $i++) {
            if (($a[$i] ?? null) !== ($b[$i] ?? null)) {
                $x = (string) ($a[$i] ?? '(none)'); $y = (string) ($b[$i] ?? '(none)');
                for ($k = 0, $m = min(strlen($x), strlen($y)); $k < $m && $x[$k] === $y[$k]; $k++);
                $from = max(0, $k - 60);
                echo "  line $i, first difference at byte $k\n    want: ..." . substr($x, $from, 160) . "\n    got : ..." . substr($y, $from, 160) . "\n"; $shown++;
            }
        }
    }
}
exit($failed ? 1 : 0);
