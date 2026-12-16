<?php if (!defined('ABSPATH')) { exit; } ?>
<p>You need a <b>Google Places API key</b> of your own. It lets your site ask Google for your business details and reviews. Setting one up is done once, in Google's console.</p>

<h3 id="fig_api_key">Create your API key</h3>
<ol>
    <li>Sign in to the <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a> and create a project, or pick one you already have.</li>
    <li>Add a <a href="https://console.cloud.google.com/billing" target="_blank" rel="noopener">billing account</a> to that project. Google does not answer Places requests without one, even when your usage stays within the free allowance.</li>
    <li>Turn on <a href="https://console.cloud.google.com/apis/library/places.googleapis.com" target="_blank" rel="noopener">Places API (New)</a> for the project. If your project already has the older <b>Places API</b> turned on, that works too, but read the note on restrictions in step 5.</li>
    <li>Open <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Credentials</a>, choose <b>Create credentials</b>, then <b>API key</b>.</li>
    <li>Restrict the key, so nobody else can spend your allowance with it. First, and most important, under API restrictions allow only the Places API you turned on: that limits what a leaked key can do, whatever site it is used from. A website restriction alone is not enough, because anyone can send a made up website name with a request. Then under application restrictions choose <b>Websites</b> and add <code><?php echo esc_html(trailingslashit(home_url('/')) . '*'); ?></code>. <br>Website restrictions work with Places API (New) only. The older Places API refuses such keys, so if it is all your project has, restrict by <b>IP addresses</b> instead, using your server's outgoing address.</li>
    <li>Copy the key, paste it into <a href="<?php echo esc_url(admin_url('admin.php?page=grw-settings')); ?>">Settings</a> and save. The plugin tries the key straight away and shows Google's message if it is refused.</li>
</ol>
<p>Also set a <b>daily quota cap</b>: in the Cloud Console open <a href="https://console.cloud.google.com/apis/api/places.googleapis.com/quotas" target="_blank" rel="noopener">Quotas</a> for the Places API and lower the daily request limit to a few hundred. Refreshing a few places a day needs far fewer, and a cap means a leaked key can never run up a large bill. Replace the key about once a year.</p>
<p>A new key, or a new restriction, can take a few minutes to start working.</p>

<h3 id="place_id">Find your business</h3>
<p>When you <a href="<?php echo esc_url(admin_url('admin.php?page=grw-widget')); ?>">create a widget</a>, type your business name and address and pick it from the suggestions.</p>
<p>If it is not suggested, paste its <b>Place ID</b> into the same box. A Place ID usually begins with <code>ChIJ</code>, and Google's <a href="https://developers.google.com/maps/documentation/places/web-service/place-id" target="_blank" rel="noopener">Place ID Finder</a> will show you yours. A Place ID is not the same thing as an API key.</p>
