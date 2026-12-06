<?php
/**
 * Plugin Name:       SiteBrainly Visitor Assistant
 * Plugin URI:        https://sitebrainly.com/integrations/wordpress
 * Description:       Connects your website to SiteBrainly, an AI assistant that answers your visitors' questions from your own pages. No code to copy.
 * Version:           1.0.0
 * Requires at least: 5.0
 * Requires PHP:      7.2
 * Author:            SiteBrainly
 * Author URI:        https://sitebrainly.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sitebrainly-visitor-assistant
 */

if (! defined('ABSPATH')) {
    exit;
}

define('SITEBRAINLY_VERSION', '1.0.0');

// A plugin downloaded from a website's "Embed code" page carries that website's key (preset.php),
// so activating it is all it takes. The plain download has no preset and uses the Connect button.
if (file_exists(__DIR__.'/preset.php')) {
    require_once __DIR__.'/preset.php';
}

if (! defined('SITEBRAINLY_APP_URL')) {
    define('SITEBRAINLY_APP_URL', 'https://sitebrainly.com');
}

const SITEBRAINLY_OPTION = 'sitebrainly_site_key';

function sitebrainly_valid_key($key)
{
    return is_string($key) && preg_match('/^sb_[a-z0-9]{8,64}$/', $key) === 1;
}

function sitebrainly_key()
{
    $key = get_option(SITEBRAINLY_OPTION, '');

    return sitebrainly_valid_key($key) ? $key : '';
}

function sitebrainly_settings_url($args = [])
{
    return add_query_arg($args, admin_url('options-general.php?page=sitebrainly'));
}

/* Activation: use the preset key when there is no key yet. */
register_activation_hook(__FILE__, function () {
    if (sitebrainly_key() === '' && defined('SITEBRAINLY_PRESET_KEY') && sitebrainly_valid_key(SITEBRAINLY_PRESET_KEY)) {
        update_option(SITEBRAINLY_OPTION, SITEBRAINLY_PRESET_KEY);
    }
    set_transient('sitebrainly_activated', 1, 60);
});

/* After activation, open the settings page so the person sees it's connected (or can connect). */
add_action('admin_init', function () {
    if (get_transient('sitebrainly_activated')) {
        delete_transient('sitebrainly_activated');
        if (! isset($_GET['activate-multi']) && current_user_can('manage_options')) {
            wp_safe_redirect(sitebrainly_settings_url());
            exit;
        }
    }
});

/* The chatbot on every public page. */
add_action('wp_enqueue_scripts', function () {
    $key = sitebrainly_key();
    if ($key === '') {
        return;
    }
    wp_enqueue_script('sitebrainly-widget', SITEBRAINLY_APP_URL.'/widget.js', [], null, true);
});

add_filter('script_loader_tag', function ($tag, $handle) {
    if ($handle !== 'sitebrainly-widget') {
        return $tag;
    }
    $key = sitebrainly_key();

    return str_replace(' src=', ' data-site="'.esc_attr($key).'" async src=', $tag);
}, 10, 2);

/* Settings → SiteBrainly */
add_action('admin_menu', function () {
    add_options_page('SiteBrainly', 'SiteBrainly', 'manage_options', 'sitebrainly', 'sitebrainly_settings_page');
});

/* Styles and scripts for the settings page only. */
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'settings_page_sitebrainly') {
        return;
    }
    wp_enqueue_style('sitebrainly-admin', plugins_url('assets/admin.css', __FILE__), [], SITEBRAINLY_VERSION);
    wp_enqueue_script('sitebrainly-admin', plugins_url('assets/admin.js', __FILE__), [], SITEBRAINLY_VERSION, true);
});

add_filter('plugin_action_links_'.plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="'.esc_url(sitebrainly_settings_url()).'">'.esc_html__('Settings', 'sitebrainly-visitor-assistant').'</a>');

    return $links;
});

/* Connect: send the admin to SiteBrainly, which sends them back here with the website's key. */
add_action('admin_post_sitebrainly_start', function () {
    if (! current_user_can('manage_options')) {
        wp_die(esc_html__('You are not allowed to do this.', 'sitebrainly-visitor-assistant'));
    }
    check_admin_referer('sitebrainly_start');

    $state = wp_generate_password(32, false);
    set_transient('sitebrainly_state_'.get_current_user_id(), $state, 30 * MINUTE_IN_SECONDS);

    $url = add_query_arg([
        'site_url' => rawurlencode(home_url('/')),
        'return' => rawurlencode(admin_url('admin-post.php?action=sitebrainly_connect')),
        'state' => $state,
    ], SITEBRAINLY_APP_URL.'/connect/wordpress');

    wp_redirect($url); // External on purpose.
    exit;
});

add_action('admin_post_sitebrainly_connect', function () {
    if (! current_user_can('manage_options')) {
        wp_die(esc_html__('You are not allowed to do this.', 'sitebrainly-visitor-assistant'));
    }

    $saved = get_transient('sitebrainly_state_'.get_current_user_id());
    $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
    $key = isset($_GET['site_key']) ? sanitize_text_field(wp_unslash($_GET['site_key'])) : '';

    if (! $saved || ! hash_equals($saved, $state) || ! sitebrainly_valid_key($key)) {
        wp_safe_redirect(sitebrainly_settings_url(['sitebrainly' => 'failed']));
        exit;
    }

    delete_transient('sitebrainly_state_'.get_current_user_id());
    update_option(SITEBRAINLY_OPTION, $key);
    wp_safe_redirect(sitebrainly_settings_url(['sitebrainly' => 'connected']));
    exit;
});

add_action('admin_post_sitebrainly_save', function () {
    if (! current_user_can('manage_options')) {
        wp_die(esc_html__('You are not allowed to do this.', 'sitebrainly-visitor-assistant'));
    }
    check_admin_referer('sitebrainly_save');

    if (isset($_POST['disconnect'])) {
        delete_option(SITEBRAINLY_OPTION);
        wp_safe_redirect(sitebrainly_settings_url(['sitebrainly' => 'disconnected']));
        exit;
    }

    $key = isset($_POST['site_key']) ? trim(sanitize_text_field(wp_unslash($_POST['site_key']))) : '';
    // Accept the whole embed code too: pick the data-site value out of it.
    if (preg_match('/sb_[a-z0-9]{8,64}/', $key, $m)) {
        $key = $m[0];
    }
    if (! sitebrainly_valid_key($key)) {
        wp_safe_redirect(sitebrainly_settings_url(['sitebrainly' => 'invalid']));
        exit;
    }

    update_option(SITEBRAINLY_OPTION, $key);
    wp_safe_redirect(sitebrainly_settings_url(['sitebrainly' => 'connected']));
    exit;
});

/* Nudge on the Plugins page and dashboard until connected. */
add_action('admin_notices', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (sitebrainly_key() !== '' || ! current_user_can('manage_options') || ! $screen || ! in_array($screen->id, ['plugins', 'dashboard'], true)) {
        return;
    }
    echo '<div class="notice notice-info"><p>'
        .esc_html__('Your SiteBrainly chatbot is almost ready.', 'sitebrainly-visitor-assistant')
        .' <a href="'.esc_url(sitebrainly_settings_url()).'"><strong>'.esc_html__('Connect it now', 'sitebrainly-visitor-assistant').'</strong></a></p></div>';
});

function sitebrainly_settings_page()
{
    if (! current_user_can('manage_options')) {
        return;
    }
    $key = sitebrainly_key();
    $status = isset($_GET['sitebrainly']) ? sanitize_key(wp_unslash($_GET['sitebrainly'])) : '';
    $messages = [
        'connected' => ['success', __('Connected. Your chatbot now shows on every page of your website.', 'sitebrainly-visitor-assistant')],
        'disconnected' => ['info', __('Disconnected. The chatbot no longer shows on your website.', 'sitebrainly-visitor-assistant')],
        'failed' => ['error', __('That didn\'t work. Please click Connect again.', 'sitebrainly-visitor-assistant')],
        'invalid' => ['error', __('That isn\'t a SiteBrainly site key. It starts with sb_ and is on your website\'s "Embed code" page.', 'sitebrainly-visitor-assistant')],
    ];
    $domain = wp_parse_url(home_url('/'), PHP_URL_HOST);
    $dashboard = SITEBRAINLY_APP_URL.'/dashboard';
    ?>
    <div class="wrap sbai">
        <div class="sbai-header">
            <div class="sbai-brand">
                <span class="sbai-logo" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 40 40" fill="none"><rect x="3" y="4" width="34" height="26" rx="9" fill="#fff"/><path d="M12 30 10 37 19 30" fill="#fff"/><path d="M14 17.5c0-3 2.2-5 5-5 1.2 0 2.3.4 3 1.1.8-.7 1.8-1.1 3-1.1 2.6 0 4.6 2 4.6 4.7 0 2.9-2.3 5-5.3 5H19c-2.9 0-5-1.9-5-4.7z" stroke="#5b3df5" stroke-width="2.2" stroke-linejoin="round"/><path d="M22 13.6v8.4" stroke="#5b3df5" stroke-width="2.2" stroke-linecap="round"/></svg>
                </span>
                <div>
                    <h1>SiteBrainly</h1>
                    <p><?php esc_html_e('AI chatbot that replies to your visitors, 24/7', 'sitebrainly-visitor-assistant'); ?></p>
                </div>
            </div>
            <div class="sbai-header-links">
                <a href="<?php echo esc_url($dashboard); ?>" target="_blank" rel="noopener"><?php esc_html_e('Dashboard', 'sitebrainly-visitor-assistant'); ?> &#8599;</a>
                <a href="<?php echo esc_url(SITEBRAINLY_APP_URL); ?>" target="_blank" rel="noopener"><?php esc_html_e('Help', 'sitebrainly-visitor-assistant'); ?> &#8599;</a>
            </div>
        </div>
        <hr class="wp-header-end">

        <?php if (isset($messages[$status])) : ?>
            <div class="notice notice-<?php echo esc_attr($messages[$status][0]); ?> is-dismissible"><p><?php echo esc_html($messages[$status][1]); ?></p></div>
        <?php endif; ?>

        <div class="sbai-grid">
        <?php if ($key !== '') : ?>
            <div class="sbai-main">
                <div class="sbai-card">
                    <div class="sbai-status">
                        <span class="sbai-pill"><span class="sbai-dot"></span><?php esc_html_e('Live', 'sitebrainly-visitor-assistant'); ?></span>
                        <h2>
                            <?php
                            /* translators: %s: the website's domain name, e.g. example.com */
                            echo wp_kses(
                                sprintf(esc_html__('Your chatbot is live on %s', 'sitebrainly-visitor-assistant'), '<span class="sbai-domain">'.esc_html($domain).'</span>'),
                                ['span' => ['class' => []]]
                            );
                            ?>
                        </h2>
                        <p class="sbai-muted"><?php esc_html_e('Visitors can now chat with your AI assistant on every page of your website.', 'sitebrainly-visitor-assistant'); ?></p>
                    </div>
                    <div class="sbai-actions">
                        <a class="sbai-btn sbai-btn-primary" href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('View your website', 'sitebrainly-visitor-assistant'); ?> &#8599;</a>
                        <a class="sbai-btn sbai-btn-secondary" href="<?php echo esc_url($dashboard); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open SiteBrainly dashboard', 'sitebrainly-visitor-assistant'); ?> &#8599;</a>
                    </div>
                    <div class="sbai-key">
                        <label for="sbai-site-key"><?php esc_html_e('Site key', 'sitebrainly-visitor-assistant'); ?></label>
                        <div class="sbai-key-row">
                            <input type="text" id="sbai-site-key" value="<?php echo esc_attr($key); ?>" readonly>
                            <button type="button" class="sbai-btn sbai-btn-secondary" data-sbai-copy="sbai-site-key" data-copied="<?php esc_attr_e('Copied', 'sitebrainly-visitor-assistant'); ?>"><?php esc_html_e('Copy', 'sitebrainly-visitor-assistant'); ?></button>
                        </div>
                    </div>
                </div>

                <div class="sbai-card">
                    <h2><?php esc_html_e('Manage your chatbot', 'sitebrainly-visitor-assistant'); ?></h2>
                    <p class="sbai-muted"><?php esc_html_e('Changes you make in your SiteBrainly dashboard show on this website straight away.', 'sitebrainly-visitor-assistant'); ?></p>
                    <div class="sbai-tiles">
                        <a class="sbai-tile" href="<?php echo esc_url($dashboard); ?>" target="_blank" rel="noopener">
                            <span class="sbai-tile-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5b3df5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg></span>
                            <h3><?php esc_html_e('Design', 'sitebrainly-visitor-assistant'); ?></h3>
                            <span class="sbai-small"><?php esc_html_e('Colors, logo, position and welcome message.', 'sitebrainly-visitor-assistant'); ?></span>
                            <span class="sbai-tile-link"><?php esc_html_e('Open', 'sitebrainly-visitor-assistant'); ?> &#8599;</span>
                        </a>
                        <a class="sbai-tile" href="<?php echo esc_url($dashboard); ?>" target="_blank" rel="noopener">
                            <span class="sbai-tile-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5b3df5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9l-4-4L4 16v4zM13.5 6.5l4 4"/></svg></span>
                            <h3><?php esc_html_e('Answers & FAQs', 'sitebrainly-visitor-assistant'); ?></h3>
                            <span class="sbai-small"><?php esc_html_e('Edit what your chatbot knows and add your own answers.', 'sitebrainly-visitor-assistant'); ?></span>
                            <span class="sbai-tile-link"><?php esc_html_e('Open', 'sitebrainly-visitor-assistant'); ?> &#8599;</span>
                        </a>
                        <a class="sbai-tile" href="<?php echo esc_url($dashboard); ?>" target="_blank" rel="noopener">
                            <span class="sbai-tile-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5b3df5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h11a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H9l-4 3v-3H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg></span>
                            <h3><?php esc_html_e('Chats & leads', 'sitebrainly-visitor-assistant'); ?></h3>
                            <span class="sbai-small"><?php esc_html_e('Read conversations and see who left their details.', 'sitebrainly-visitor-assistant'); ?></span>
                            <span class="sbai-tile-link"><?php esc_html_e('Open', 'sitebrainly-visitor-assistant'); ?> &#8599;</span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="sbai-side">
                <div class="sbai-card">
                    <h2><?php esc_html_e('Need help?', 'sitebrainly-visitor-assistant'); ?></h2>
                    <p class="sbai-small sbai-muted"><?php esc_html_e('Guides and answers to common questions are on the SiteBrainly website.', 'sitebrainly-visitor-assistant'); ?></p>
                    <a class="sbai-small" href="<?php echo esc_url(SITEBRAINLY_APP_URL); ?>" target="_blank" rel="noopener"><?php esc_html_e('Visit sitebrainly.com', 'sitebrainly-visitor-assistant'); ?> &#8599;</a>
                </div>
                <div class="sbai-card">
                    <h2><?php esc_html_e('Disconnect', 'sitebrainly-visitor-assistant'); ?></h2>
                    <p class="sbai-small sbai-muted"><?php esc_html_e('Removes the chatbot from this website. Your SiteBrainly account and settings are kept.', 'sitebrainly-visitor-assistant'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="sitebrainly_save">
                        <?php wp_nonce_field('sitebrainly_save'); ?>
                        <button type="submit" name="disconnect" value="1" class="sbai-link-danger" data-sbai-confirm="<?php echo esc_attr__('Remove the chatbot from this website?', 'sitebrainly-visitor-assistant'); ?>"><?php esc_html_e('Disconnect this website', 'sitebrainly-visitor-assistant'); ?></button>
                    </form>
                </div>
            </div>
        <?php else : ?>
            <div class="sbai-main">
                <div class="sbai-card sbai-hero">
                    <div>
                        <div class="sbai-eyebrow"><?php esc_html_e('Get started', 'sitebrainly-visitor-assistant'); ?></div>
                        <h2><?php esc_html_e('Add an AI chatbot to your website in under a minute', 'sitebrainly-visitor-assistant'); ?></h2>
                        <p class="sbai-lead"><?php esc_html_e('SiteBrainly reads your pages and answers your visitors\' questions day and night. No code to copy.', 'sitebrainly-visitor-assistant'); ?></p>
                        <ol class="sbai-steps">
                            <li><span class="sbai-num">1</span><?php esc_html_e('Click "Connect to SiteBrainly"', 'sitebrainly-visitor-assistant'); ?></li>
                            <li><span class="sbai-num">2</span><?php esc_html_e('Log in, or create a free account', 'sitebrainly-visitor-assistant'); ?></li>
                            <li><span class="sbai-num">3</span><?php esc_html_e('Choose this website. Your chatbot goes live.', 'sitebrainly-visitor-assistant'); ?></li>
                        </ol>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="sitebrainly_start">
                            <?php wp_nonce_field('sitebrainly_start'); ?>
                            <button type="submit" class="sbai-btn sbai-btn-primary sbai-btn-lg"><?php esc_html_e('Connect to SiteBrainly', 'sitebrainly-visitor-assistant'); ?> &rarr;</button>
                        </form>
                        <p class="sbai-note"><?php esc_html_e('No account yet? You can create a free one on the next screen.', 'sitebrainly-visitor-assistant'); ?></p>
                    </div>
                    <div class="sbai-preview" aria-hidden="true">
                        <div class="sbai-chat">
                            <div class="sbai-chat-head">
                                <span class="sbai-chat-av"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linejoin="round"><path d="M4 5h16v11H9l-5 4z"/></svg></span>
                                <div><strong><?php echo esc_html($domain); ?></strong><span><?php esc_html_e('Online · replies instantly', 'sitebrainly-visitor-assistant'); ?></span></div>
                            </div>
                            <div class="sbai-chat-body">
                                <div class="sbai-bubble sbai-bubble-bot"><?php esc_html_e('Hi! How can I help you today?', 'sitebrainly-visitor-assistant'); ?></div>
                                <div class="sbai-bubble sbai-bubble-me"><?php esc_html_e('Do you deliver on weekends?', 'sitebrainly-visitor-assistant'); ?></div>
                                <div class="sbai-bubble sbai-bubble-bot"><?php esc_html_e('Yes! We deliver every day, including Saturday and Sunday.', 'sitebrainly-visitor-assistant'); ?></div>
                            </div>
                            <div class="sbai-chat-foot"><?php esc_html_e('Example of your chatbot', 'sitebrainly-visitor-assistant'); ?></div>
                        </div>
                    </div>
                </div>

                <div class="sbai-card">
                    <h2><?php esc_html_e('Already have a site key?', 'sitebrainly-visitor-assistant'); ?></h2>
                    <p class="sbai-muted"><?php esc_html_e('Find it on your website\'s "Embed code" page in SiteBrainly. Pasting the whole embed code works too.', 'sitebrainly-visitor-assistant'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="sbai-keyform">
                        <input type="hidden" name="action" value="sitebrainly_save">
                        <?php wp_nonce_field('sitebrainly_save'); ?>
                        <label for="sbai-paste-key" class="screen-reader-text"><?php esc_html_e('Site key', 'sitebrainly-visitor-assistant'); ?></label>
                        <input type="text" id="sbai-paste-key" name="site_key" placeholder="sb_..." autocomplete="off">
                        <button type="submit" class="sbai-btn sbai-btn-secondary"><?php esc_html_e('Save key', 'sitebrainly-visitor-assistant'); ?></button>
                    </form>
                </div>
            </div>

            <div class="sbai-side">
                <div class="sbai-card">
                    <h2><?php esc_html_e('What your chatbot does', 'sitebrainly-visitor-assistant'); ?></h2>
                    <ul class="sbai-list">
                        <li><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#12805c" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg><span><?php esc_html_e('Learns from your website\'s pages', 'sitebrainly-visitor-assistant'); ?></span></li>
                        <li><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#12805c" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg><span><?php esc_html_e('Answers visitors 24/7, in their language', 'sitebrainly-visitor-assistant'); ?></span></li>
                        <li><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#12805c" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg><span><?php esc_html_e('Sends new leads to your inbox', 'sitebrainly-visitor-assistant'); ?></span></li>
                        <li><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#12805c" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg><span><?php esc_html_e('Matches your brand colors and logo', 'sitebrainly-visitor-assistant'); ?></span></li>
                    </ul>
                    <div class="sbai-free"><?php esc_html_e('Free plan available. No credit card needed.', 'sitebrainly-visitor-assistant'); ?></div>
                </div>
            </div>
        <?php endif; ?>
        </div>
    </div>
    <?php
}
