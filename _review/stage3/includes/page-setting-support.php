<?php if (!defined('ABSPATH')) { exit; } ?>
<div class="grw-support-question">
    <h3>Why are there only a few reviews?</h3>
    <p>Google sends at most five reviews each time it is asked, and chooses which. The plugin keeps every review it receives, so the collection can grow over time, but it cannot ask for your full history.</p>
    <p>With the older Places API, a refresh asks for your newest reviews. Places API (New) offers no such choice and sends the reviews Google considers most relevant, so a brand new review may not appear.</p>
</div>

<div class="grw-support-question">
    <h3>Why have my reviews stopped updating?</h3>
    <p>Your widget keeps showing the reviews it already has, so a problem can go unnoticed. Check these in order:</p>
    <ol>
        <li>An API key is saved in <a href="<?php echo esc_url(admin_url('admin.php?page=grw-settings')); ?>">Settings</a>, and saving it again shows no error.</li>
        <li>Billing is still active on the key's Google Cloud project.</li>
        <li>The refresh schedule is enabled on the Maintenance tab.</li>
        <li>Refreshing runs on WordPress's scheduler, which needs visits to your site, or a server cron job, to run on time.</li>
    </ol>
</div>

<div class="grw-support-question">
    <h3>Google says my key is not allowed. What now?</h3>
    <p>Google's message usually names the cause. The common ones are:</p>
    <ul>
        <li>Billing is not enabled on the project.</li>
        <li>Neither Places API (New) nor the older Places API is turned on.</li>
        <li>The website restriction does not match this site's address, <code><?php echo esc_html(trailingslashit(home_url('/'))); ?></code>. Check <code>www</code> and <code>https</code>.</li>
        <li>The key is restricted to websites, but the project has only the older Places API, which does not accept such keys.</li>
        <li>The key's API restrictions leave out the Places API.</li>
    </ul>
    <p>The <a href="<?php echo esc_url(admin_url('admin.php?page=grw-support&grw_tab=fig#fig_api_key')); ?>">setup guide</a> covers each step.</p>
</div>

<div class="grw-support-question">
    <h3>My business does not show up when I search.</h3>
    <p>Paste its Place ID into the search box instead. The <a href="<?php echo esc_url(admin_url('admin.php?page=grw-support&grw_tab=fig#place_id')); ?>">setup guide</a> shows where to find it.</p>
</div>

<div class="grw-support-question">
    <h3>Still stuck?</h3>
    <p>Email <a href="mailto:support@appsunder.com">support@appsunder.com</a> with:</p>
    <ul>
        <li>what you expected and what happened instead;</li>
        <li>the address of the page showing the problem, and of your business on Google Maps;</li>
        <li>a screenshot, if it is something you can see;</li>
        <li>the debug information from the Maintenance tab.</li>
    </ul>
    <p>Never send your API key.</p>
</div>
