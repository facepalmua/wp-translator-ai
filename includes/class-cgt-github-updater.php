<?php

if (!defined('ABSPATH')) {
    exit;
}

class CGT_GitHub_Updater {
    private static $instance = null;
    private $plugin_file;
    private $plugin_data;
    private $github_username;
    private $github_repo;
    private $github_token;
    private $plugin_slug;
    private $version;
    private $update_path;
    
    private function __construct() {
        $this->plugin_file = dirname(__DIR__) . '/chatgpt-translate.php';
        $this->plugin_data = get_plugin_data($this->plugin_file);
        $this->plugin_slug = plugin_basename($this->plugin_file);
        $this->version = $this->plugin_data['Version'];
        $this->update_path = plugin_basename(__FILE__);
        
        // GitHub repository details - loaded from options
        $this->github_username = get_option('cgt_github_username', '');
        $this->github_repo = get_option('cgt_github_repo', '');
        $this->github_token = get_option('cgt_github_token', '');
        
        // Set up hooks
        add_filter('pre_set_site_transient_update_plugins', array($this, 'check_for_update'));
        add_filter('plugins_api', array($this, 'plugin_popup'), 10, 3);
        add_filter('upgrader_post_install', array($this, 'after_install'), 10, 3);
        
        // Add admin hooks
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_post_cgt_clear_update_cache', array($this, 'clear_update_cache'));
        add_action('admin_notices', array($this, 'admin_notices'));
        add_filter('plugin_action_links_' . $this->plugin_slug, array($this, 'plugin_action_links'));
        add_filter('plugin_row_meta', array($this, 'plugin_row_meta'), 10, 2);
        
        // Add HTTP request filter for authenticated downloads
        add_filter('http_request_args', array($this, 'http_request_args'), 10, 2);
    }
    
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Check for updates from GitHub
     */
    public function check_for_update($transient) {
        if (empty($transient->checked)) {
            return $transient;
        }
        
        // Check if we have a cached result
        $remote_version = get_transient('cgt_github_update_' . $this->plugin_slug);
        
        if (false === $remote_version) {
            $remote_version = $this->get_remote_version();
            
            if (!is_wp_error($remote_version)) {
                // Cache for 12 hours
                set_transient('cgt_github_update_' . $this->plugin_slug, $remote_version, 12 * HOUR_IN_SECONDS);
            }
        }
        
        if (!is_wp_error($remote_version) && version_compare($this->version, $remote_version['version'], '<')) {
            $transient->response[$this->plugin_slug] = (object) array(
                'slug' => dirname($this->plugin_slug),
                'plugin' => $this->plugin_slug,
                'new_version' => $remote_version['version'],
                'url' => $this->plugin_data['PluginURI'],
                'package' => $remote_version['download_url'],
                'tested' => get_bloginfo('version'),
                'requires_php' => '7.4',
                'compatibility' => new stdClass()
            );
        }
        
        return $transient;
    }
    
    /**
     * Get remote version from GitHub API
     */
    private function get_remote_version() {
        if (empty($this->github_token)) {
            return new WP_Error('no_token', 'GitHub token not configured');
        }
        
        $request_url = sprintf(
            'https://api.github.com/repos/%s/%s/releases/latest',
            $this->github_username,
            $this->github_repo
        );
        
        // Fine-grained tokens use Bearer instead of token
        $auth_header = strpos($this->github_token, 'github_pat_') === 0 ? 
            'Bearer ' . $this->github_token : 
            'token ' . $this->github_token;
            
        $request_args = array(
            'headers' => array(
                'Authorization' => $auth_header,
                'User-Agent' => 'WordPress/' . get_bloginfo('version') . '; ' . home_url(),
                'Accept' => 'application/vnd.github.v3+json'
            ),
            'timeout' => 30
        );
        
        $response = wp_remote_get($request_url, $request_args);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            $response_body = wp_remote_retrieve_body($response);
            return new WP_Error('github_error', 'GitHub API returned: ' . $response_code . ' - ' . $response_body);
        }
        
        $body = wp_remote_retrieve_body($response);
        $release_data = json_decode($body, true);
        
        if (!$release_data || !isset($release_data['tag_name'])) {
            return new WP_Error('invalid_response', 'Invalid GitHub API response');
        }
        
        // Find the main plugin zip asset
        $download_url = null;
        if (isset($release_data['assets'])) {
            foreach ($release_data['assets'] as $asset) {
                if (strpos($asset['name'], '.zip') !== false) {
                    $download_url = $asset['browser_download_url'];
                    break;
                }
            }
        }
        
        // If no zip asset found, use the source code zip
        if (!$download_url) {
            $download_url = $release_data['zipball_url'];
        }
        
        return array(
            'version' => ltrim($release_data['tag_name'], 'v'),
            'download_url' => $this->get_authenticated_download_url($download_url),
            'details_url' => $release_data['html_url'],
            'release_notes' => $release_data['body']
        );
    }
    
    /**
     * Get authenticated download URL for private repository
     */
    private function get_authenticated_download_url($url) {
        // For zipball URLs (source code), return as-is since they work with our auth headers
        if (strpos($url, 'zipball') !== false) {
            return $url;
        }
        
        // For asset downloads, we'll need to handle authentication differently
        // But for now, return the URL as-is
        return $url;
    }
    
    /**
     * Plugin information popup
     */
    public function plugin_popup($result, $action, $args) {
        if ($action !== 'plugin_information') {
            return $result;
        }
        
        if ($args->slug !== dirname($this->plugin_slug)) {
            return $result;
        }
        
        $remote_version = $this->get_remote_version();
        
        if (is_wp_error($remote_version)) {
            return $result;
        }
        
        return (object) array(
            'name' => $this->plugin_data['Name'],
            'slug' => dirname($this->plugin_slug),
            'version' => $remote_version['version'],
            'author' => $this->plugin_data['AuthorName'],
            'author_profile' => $this->plugin_data['AuthorURI'],
            'last_updated' => date('Y-m-d'),
            'homepage' => $this->plugin_data['PluginURI'],
            'short_description' => $this->plugin_data['Description'],
            'sections' => array(
                'description' => $this->plugin_data['Description'],
                'changelog' => $remote_version['release_notes']
            ),
            'download_link' => $remote_version['download_url'],
            'tested' => get_bloginfo('version'),
            'requires_php' => '7.4'
        );
    }
    
    /**
     * Post-install hook
     */
    public function after_install($response, $hook_extra, $result) {
        global $wp_filesystem;
        
        $install_directory = plugin_dir_path($this->plugin_file);
        $wp_filesystem->move($result['destination'], $install_directory);
        $result['destination'] = $install_directory;
        
        if ($this->plugin_slug) {
            activate_plugin($this->plugin_slug);
        }
        
        return $result;
    }
    
    /**
     * Add admin menu for updater settings
     */
    public function add_admin_menu() {
        add_submenu_page(
            'cgt-settings',
            'GitHub Updater',
            'GitHub Updater',
            'manage_options',
            'cgt-github-updater',
            array($this, 'admin_page')
        );
    }
    
    /**
     * Admin page for GitHub updater
     */
    public function admin_page() {
        if (isset($_POST['submit'])) {
            $github_token = sanitize_text_field($_POST['github_token']);
            $github_username = sanitize_text_field($_POST['github_username']);
            $github_repo = sanitize_text_field($_POST['github_repo']);
            
            update_option('cgt_github_token', $github_token);
            update_option('cgt_github_username', $github_username);
            update_option('cgt_github_repo', $github_repo);
            
            $this->github_token = $github_token;
            $this->github_username = $github_username;
            $this->github_repo = $github_repo;
            
            echo '<div class="notice notice-success"><p>Settings saved!</p></div>';
        }
        
        $github_token = get_option('cgt_github_token', '');
        $github_username = get_option('cgt_github_username', '');
        $github_repo = get_option('cgt_github_repo', '');
        
        // Get update status
        $remote_version = get_transient('cgt_github_update_' . $this->plugin_slug);
        $update_available = false;
        
        if ($remote_version && !is_wp_error($remote_version)) {
            $update_available = version_compare($this->version, $remote_version['version'], '<');
        }
        
        ?>
        <div class="wrap">
            <h1>GitHub Updater Settings</h1>
            
            <div class="card">
                <h2>Current Status</h2>
                <table class="form-table">
                    <tr>
                        <th>Current Version:</th>
                        <td><strong><?php echo esc_html($this->version); ?></strong></td>
                    </tr>
                    <?php if ($remote_version && !is_wp_error($remote_version)): ?>
                    <tr>
                        <th>Latest Version:</th>
                        <td><strong><?php echo esc_html($remote_version['version']); ?></strong></td>
                    </tr>
                    <tr>
                        <th>Update Available:</th>
                        <td>
                            <?php if ($update_available): ?>
                                <span style="color: #d63638;">Yes - Update available!</span>
                            <?php else: ?>
                                <span style="color: #00a32a;">No - You have the latest version</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>
                
                <p>
                    <a href="<?php echo esc_url(admin_url('admin-post.php?action=cgt_clear_update_cache')); ?>" 
                       class="button button-secondary">Clear Update Cache & Check Now</a>
                </p>
            </div>
            
            <form method="post" action="">
                <div class="card">
                    <h2>GitHub Repository Settings</h2>
                    <table class="form-table">
                        <tr>
                            <th><label for="github_username">GitHub Username</label></th>
                            <td>
                                <input type="text" id="github_username" name="github_username" 
                                       value="<?php echo esc_attr($github_username); ?>" 
                                       class="regular-text" />
                                <p class="description">Your GitHub username or organization name</p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="github_repo">Repository Name</label></th>
                            <td>
                                <input type="text" id="github_repo" name="github_repo" 
                                       value="<?php echo esc_attr($github_repo); ?>" 
                                       class="regular-text" />
                                <p class="description">The name of your private repository</p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="github_token">GitHub Token</label></th>
                            <td>
                                <input type="password" id="github_token" name="github_token" 
                                       value="<?php echo esc_attr($github_token); ?>" 
                                       class="regular-text" />
                                <p class="description">
                                    Personal Access Token with 'repo' permissions for private repositories.
                                    <a href="https://github.com/settings/tokens" target="_blank">Generate token</a>
                                </p>
                            </td>
                        </tr>
                    </table>
                    
                    <?php submit_button(); ?>
                </div>
            </form>
            
            <div class="card">
                <h2>Instructions</h2>
                <ol>
                    <li>Create a Personal Access Token on GitHub with 'repo' permissions</li>
                    <li>Enter your GitHub username, repository name, and token above</li>
                    <li>Create releases in your GitHub repository with version tags (e.g., v1.0.5)</li>
                    <li>The plugin will automatically check for updates every 12 hours</li>
                    <li>Use the "Clear Update Cache" button to force an immediate check</li>
                </ol>
            </div>
        </div>
        <?php
    }
    
    /**
     * Clear update cache
     */
    public function clear_update_cache() {
        delete_transient('cgt_github_update_' . $this->plugin_slug);
        
        // Force WordPress to check for updates
        wp_update_plugins();
        
        wp_redirect(admin_url('admin.php?page=cgt-github-updater&cache_cleared=1'));
        exit;
    }
    
    /**
     * Admin notices
     */
    public function admin_notices() {
        if (isset($_GET['cache_cleared'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Update cache cleared and checked for new updates!</p></div>';
        }
        
        // Check if GitHub token is missing
        if (empty($this->github_token) && current_user_can('manage_options')) {
            echo '<div class="notice notice-warning"><p>ChatGPT Translate: Please configure your GitHub token in <a href="' . admin_url('admin.php?page=cgt-github-updater') . '">GitHub Updater settings</a> to receive automatic updates.</p></div>';
        }
    }
    
    /**
     * Get GitHub configuration
     */
    public function get_github_config() {
        return array(
            'username' => get_option('cgt_github_username', $this->github_username),
            'repo' => get_option('cgt_github_repo', $this->github_repo),
            'token' => get_option('cgt_github_token', $this->github_token)
        );
    }
    
    /**
     * Test GitHub connection
     */
    public function test_github_connection() {
        $config = $this->get_github_config();
        
        if (empty($config['token'])) {
            return new WP_Error('no_token', 'GitHub token not configured');
        }
        
        $request_url = sprintf(
            'https://api.github.com/repos/%s/%s',
            $config['username'],
            $config['repo']
        );
        
        // Fine-grained tokens use Bearer instead of token
        $auth_header = strpos($config['token'], 'github_pat_') === 0 ? 
            'Bearer ' . $config['token'] : 
            'token ' . $config['token'];
            
        $request_args = array(
            'headers' => array(
                'Authorization' => $auth_header,
                'User-Agent' => 'WordPress/' . get_bloginfo('version'),
                'Accept' => 'application/vnd.github.v3+json'
            ),
            'timeout' => 15
        );
        
        $response = wp_remote_get($request_url, $request_args);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            return new WP_Error('github_error', 'GitHub API returned: ' . $response_code);
        }
        
        return true;
    }
    
    /**
     * Add plugin action links (Settings, Check for Updates)
     */
    public function plugin_action_links($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=cgt-github-updater') . '">Settings</a>';
        $update_link = '<a href="' . admin_url('admin-post.php?action=cgt_clear_update_cache') . '">Check for Updates</a>';
        
        array_unshift($links, $settings_link, $update_link);
        return $links;
    }
    
    /**
     * Add plugin row meta (additional info below plugin description)
     */
    public function plugin_row_meta($links, $file) {
        if ($file === $this->plugin_slug) {
            $github_link = '<a href="https://github.com/' . $this->github_username . '/' . $this->github_repo . '" target="_blank">GitHub Repository</a>';
            $links[] = $github_link;
        }
        return $links;
    }
    
    /**
     * Add authentication headers for GitHub API requests
     */
    public function http_request_args($args, $url) {
        // Only add auth headers for GitHub API requests
        if (strpos($url, 'api.github.com') !== false || 
            (strpos($url, 'github.com') !== false && strpos($url, $this->github_repo) !== false)) {
            
            // Use the same auth logic as in get_remote_version
            $auth_header = strpos($this->github_token, 'github_pat_') === 0 ? 
                'Bearer ' . $this->github_token : 
                'token ' . $this->github_token;
                
            $args['headers']['Authorization'] = $auth_header;
            $args['headers']['Accept'] = 'application/vnd.github.v3+json';
            $args['headers']['User-Agent'] = 'WordPress/' . get_bloginfo('version') . '; ' . home_url();
        }
        
        return $args;
    }
}