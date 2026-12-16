<?php
if (!defined('ABSPATH')) { exit; }
$rsgp_revupd_cron = get_option('rsgp_revupd_cron') == '1';
$rsgp_remove_data = get_option('rsgp_remove_data') == '1';
$rsgp_debug_mode = get_option('rsgp_debug_mode') == '1';
$rsgp_dm_disp = $rsgp_debug_mode ? 'flex' : 'none';
?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php?action=grw_settings_save&grw_tab=advance')); ?>">

    <div class="grw-field">
        <div class="grw-field-label">
            <label>Automatic review refresh is <b><?php echo $rsgp_revupd_cron ? 'enabled' : 'disabled' ?></b></label>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_revupd_cron', 'grw-form_nonce_revupd_cron'); ?>
            <input type="submit" value="<?php echo $rsgp_revupd_cron ? 'Disable' : 'Enable'; ?>" name="revupd_cron" class="button" />
        </div>
    </div>

    <div class="grw-field">
        <div class="grw-field-label">
            <label>Erase everything when the plugin is deleted: <b><?php echo $rsgp_remove_data ? 'on' : 'off'; ?></b></label>
            <p class="description">Normally off, so your settings, widgets and collected reviews are still there if you install the plugin again.</p>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_remove_data', 'grw-form_nonce_remove_data'); ?>
            <input type="submit" value="<?php echo $rsgp_remove_data ? 'Disable' : 'Enable'; ?>" name="remove_data" class="button" />
        </div>
    </div>

    <div class="grw-field">
        <div class="grw-field-label">
            <label for="rsgp-retention-months">Remove reviews Google has stopped returning after (months): <b><?php echo \RSGP\Includes\Retention::months() ? (int) \RSGP\Includes\Retention::months() . ' months' : 'off'; ?></b></label>
            <p class="description">Google only returns a few reviews for a place, so the plugin keeps the older ones it has collected. Enter a number of months (3 or more) to remove a review, with its photo and text, once Google has not returned it for that long. This happens during a refresh in which every place was fetched without a failure, so a failing place delays it. A review Google still returns is never removed. Leave empty or 0 to keep them all.</p>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_save_retention', 'grw-form_nonce_save_retention'); ?>
            <input type="number" id="rsgp-retention-months" name="retention_months" min="0" max="120" value="<?php echo (int) \RSGP\Includes\Retention::months() ?: ''; ?>" class="small-text" />
            <input type="submit" value="Save" name="save_retention" class="button" />
        </div>
    </div>
    <div class="grw-field">
        <div class="grw-field-label">
            <label>Remove a reviewer's data</label>
            <p class="description">For a reviewer who asks to be removed. Type their name as shown on the review, or the link to their Google profile. Every stored review by exactly that name or link goes, with their photo and the pictures they added. Cannot be undone, and Google will bring a review back at the next refresh only if it still returns it.</p>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_remove_reviewer', 'grw-form_nonce_remove_reviewer'); ?>
            <input type="text" name="reviewer" class="regular-text" placeholder="Name or Google profile link" />
            <input type="submit" value="Remove reviewer" name="remove_reviewer" onclick="return confirm('Remove every stored review by this reviewer? This cannot be undone.')" class="button" />
        </div>
    </div>
    <?php if (\RSGP\Includes\Table_Migration::done() && \RSGP\Includes\Table_Migration::legacy_exists() && !\RSGP\Includes\Migration::original_installed()) { ?>
    <div class="grw-field">
        <div class="grw-field-label">
            <label><b>Cannot be undone.</b> Remove the old copy of the reviews</label>
            <p class="description">Before version 1.3 the reviews were kept in tables named like the original Google Reviews plugin's. They were copied to this plugin's own tables, and the old ones were left in place so you could go back. Remove them once you are sure you do not need them.</p>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_drop_legacy', 'grw-form_nonce_drop_legacy'); ?>
            <input type="submit" value="Remove old tables" name="drop_legacy" onclick="return confirm('Remove the old review tables? This cannot be undone.')" class="button" />
        </div>
    </div>
    <?php } ?>
    <div class="grw-field">
        <div class="grw-field-label">
            <label>Create any of the plugin's database tables that are missing</label>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_create_db', 'grw-form_nonce_create_db'); ?>
            <input type="submit" value="Create tables" name="create_db" onclick="return confirm('Create the missing database tables now?')" class="button" />
        </div>
    </div>
    <div class="grw-field">
        <div class="grw-field-label">
            <label><b>Cannot be undone.</b> Erases the settings, widgets and reviews, then sets the plugin up again as new</label>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_create_db', 'grw-form_nonce_create_db'); ?>
            <input type="submit" value="Start over" name="install" onclick="return confirm('Every widget and review will be erased before the plugin is set up again. Continue?')" class="button" />
            <p><label><input type="checkbox" id="install_multisite" name="install_multisite"> For all sites (WP Multisite)</label></p>
        </div>
    </div>
    <div class="grw-field">
        <div class="grw-field-label">
            <label><b>Cannot be undone.</b> Erases the plugin's settings, widgets and reviews</label>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_reset_all', 'grw-form_nonce_reset_all'); ?>
            <input type="submit" value="Erase all data" name="reset_all" onclick="return confirm('Every setting, widget and review will be erased. Continue?')" class="button" />
            <p><label><input type="checkbox" id="reset_all_multisite" name="reset_all_multisite"> For all sites (WP Multisite)</label></p>
        </div>
    </div>
    <div class="grw-field">
        <div class="grw-field-label">
            <label for="update_db_ver">Run the database upgrade again, starting from a version number</label>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_update_db', 'grw-form_nonce_update_db'); ?>
            <input type="submit" name="update_db" class="button" value="Run upgrade" />
            <input type="text" id="update_db_ver" name="update_db_ver" style="width:94px;height:22px" placeholder="version" />
        </div>
    </div>
    <div class="grw-field">
        <div class="grw-field-label">
            <label>The latest changes to the key, the settings and the stored data</label>
        </div>
        <div class="wp-review-field-option">
            <?php \RSGP\Includes\Activity_Log::render(); ?>
        </div>
    </div>
    <div id="debug_info" class="grw-field">
        <div class="grw-field-label">
            <label for="grw_debug_info">Details to send with a support request: settings, widgets and stored reviews. Your API key is left out.</label>
        </div>
        <div class="wp-review-field-option">
            <input type="button" value="Copy debug information" name="reset_all" onclick="window.grw_debug_info.select();document.execCommand('copy');window.grw_debug_msg.innerHTML='Copied. Paste it into your email.';" class="button" />
            <textarea id="grw_debug_info" style="display:block;width:30em;height:250px;margin-top:10px" onclick="window.grw_debug_info.select();document.execCommand('copy');window.grw_debug_msg.innerHTML='Copied. Paste it into your email.';" readonly><?php ob_start(); $this->debug_info->render(); echo esc_textarea(preg_replace('/([?&]key=)[\w-]+/', '$1***', ob_get_clean())); ?></textarea>
            <p id="grw_debug_msg"></p>
        </div>
    </div>
    <div class="grw-field" style="display:<?php echo esc_attr($rsgp_dm_disp); ?>">
        <div class="grw-field-label">
            <label>Debug mode is currently <b><?php echo $rsgp_debug_mode ? 'enabled' : 'disabled' ?></b></label>
        </div>
        <div class="wp-review-field-option">
            <?php wp_nonce_field('grw-wpnonce_debug_mode', 'grw-form_nonce_debug_mode'); ?>
            <input type="submit" name="debug_mode" class="button" value="<?php echo $rsgp_debug_mode ? 'Disable' : 'Enable'; ?>" />
        </div>
    </div>
</form>