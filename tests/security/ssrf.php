<?php
// The image download takes its address from an answer by Google. It must go to Google's own hosts and nowhere else.
$failures = array();
$attempted = array();

remove_all_filters('pre_http_request');
add_action('requests-requests.before_request', function ($url) use (&$attempted) {
    $attempted[] = $url;
    // WordPress before 6.2 has the older class name, and only turns its own exceptions into an error.
    $exception = class_exists('WpOrg\\Requests\\Exception') ? 'WpOrg\\Requests\\Exception' : 'Requests_Exception';
    throw new $exception('blocked by the test', 'test');
});

$helper = new RSGP\Includes\Core\Connect_Helper();
$refused = array(
    'http://127.0.0.1/a.jpg', 'http://localhost/a.jpg', 'http://10.0.0.1/a.jpg', 'http://192.168.0.1/a.jpg', 'http://172.16.0.1/a.jpg',
    'http://169.254.169.254/latest/meta-data/', 'http://[::1]/a.jpg', 'file:///etc/passwd', 'ftp://lh3.googleusercontent.com/a.jpg',
    'https://example.com/a.jpg', 'https://googleusercontent.com.example.com/a.jpg', 'https://evilgoogleapis.com/a.jpg',
);
foreach ($refused as $url) {
    $attempted = array();
    $got = $helper->upload_image($url, 'ssrf');
    if ($attempted) $failures[] = 'a request was made to ' . $url;
    if ($got !== $url) $failures[] = 'something was saved from ' . $url;
}

// From here the answer is given before WordPress looks the host up, so the test does not depend on a name server.
$asked = array();
$body = '';
add_filter('pre_http_request', function ($pre, $args, $url) use (&$asked, &$body) {
    $asked[] = $url;
    return array('headers' => array(), 'body' => $body, 'response' => array('code' => 200, 'message' => 'OK'), 'cookies' => array(), 'filename' => null);
}, 10, 3);
$files = function () {
    $dir = wp_upload_dir(null, true);
    return (array) glob($dir['path'] . '/ssrf*');
};

// An answer that is not an image is not saved.
$body = '<?php echo 1;';
$url = 'https://lh3.googleusercontent.com/b.jpg';
if ($helper->upload_image($url, 'ssrf') !== $url) $failures[] = 'something that is not an image was saved';
if ($asked !== array($url)) $failures[] = 'the answer that is not an image was never asked for';
if ($files()) $failures[] = 'a file was written: ' . implode(', ', $files());

// The control: a real Google photo is requested and saved.
$asked = array();
$body = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
$url = 'https://lh3.googleusercontent.com/a.jpg';
$saved = $helper->upload_image($url, 'ssrf');
if ($asked !== array($url)) $failures[] = 'a Google photo address was not requested';
if ($saved === $url || count($files()) !== 1) $failures[] = 'a Google photo was not saved';
array_map('wp_delete_file', $files());

if ($failures) {
    echo "FAIL image download\n  " . implode("\n  ", $failures) . "\n";
    exit(1);
}
echo "PASS image download goes to Google only and saves images only\n";
