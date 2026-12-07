<?php
/**
 * Plugin Name: PC ZA WhatsApp CRM
 * Description: South African SME WhatsApp Business CRM with POPIA consent ledger and WooCommerce bridge
 * Version: 1.0.0
 * Author: PyCentric
 * License: MIT
 * Text Domain: pc-za-whatsapp-crm
 */

defined('ABSPATH') || exit;

define('PC_ZA_WHATSAPP_CRM_VERSION', '1.0.0');
define('PC_ZA_WHATSAPP_CRM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PC_ZA_WHATSAPP_CRM_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once PC_ZA_WHATSAPP_CRM_PLUGIN_DIR . 'includes/class-autoloader.php';

register_activation_hook(__FILE__, ['PcZaWhatsappCrm\Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['PcZaWhatsappCrm\Plugin', 'deactivate']);

add_action('plugins_loaded', ['PcZaWhatsappCrm\Plugin', 'init']);

class PcZaWhatsappCrm\Plugin {
    private static ?self $instance = null;
    private \PcZaWhatsappCrm\CrmStore $store;
    private string $fernetKey;

    public static function activate(): void {
        $fernetKey = get_option('pc_za_whatsapp_crm_fernet_key');
        if (!$fernetKey) {
            $fernetKey = self::generateFernetKey();
            update_option('pc_za_whatsapp_crm_fernet_key', $fernetKey);
        }
        self::createDatabaseTables();
        flush_rewrite_rules();
    }

    public static function deactivate(): void {
        flush_rewrite_rules();
    }

    public static function init(): void {
        self::$instance = new self();
        self::$instance->registerHooks();
    }

    private function __construct() {
        $this->fernetKey = get_option('pc_za_whatsapp_crm_fernet_key');
        if (!$this->fernetKey) {
            $this->fernetKey = self::generateFernetKey();
            update_option('pc_za_whatsapp_crm_fernet_key', $this->fernetKey);
        }

        global $wpdb;
        $dsn = "mysql:host={$wpdb->dbhost};dbname={$wpdb->dbname};charset=utf8mb4";
        $pdo = new \PDO($dsn, $wpdb->dbuser, $wpdb->dbpassword, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->store = new \PcZaWhatsappCrm\CrmStore($pdo, $this->fernetKey);
    }

    public function registerHooks(): void {
        add_action('rest_api_init', [$this, 'registerRestRoutes']);
        add_action('woocommerce_new_order', [$this, 'handleNewOrder'], 10, 1);
        add_action('woocommerce_order_status_changed', [$this, 'handleOrderStatusChange'], 10, 4);
        add_shortcode('pc_za_consent_form', [$this, 'renderConsentForm']);
        add_shortcode('pc_za_inbox', [$this, 'renderInbox']);
        add_shortcode('pc_za_deals', [$this, 'renderDeals']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('admin_menu', [$this, 'addAdminMenu']);
        add_action('admin_init', [$this, 'registerSettings']);
    }

    public function registerRestRoutes(): void {
        register_rest_route('pc-za-whatsapp-crm/v1', '/consent', [
            'methods' => 'POST',
            'callback' => [$this, 'apiCreateConsent'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('pc-za-whatsapp-crm/v1', '/consent/(?P<id>[a-f0-9-]{36})', [
            'methods' => 'GET',
            'callback' => [$this, 'apiGetConsent'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('pc-za-whatsapp-crm/v1', '/consent/(?P<id>[a-f0-9-]{36})/opt-out', [
            'methods' => 'POST',
            'callback' => [$this, 'apiOptOutConsent'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('pc-za-whatsapp-crm/v1', '/messages', [
            'methods' => 'GET',
            'callback' => [$this, 'apiListMessages'],
            'permission_callback' => [$this, 'checkAdminPermission'],
        ]);

        register_rest_route('pc-za-whatsapp-crm/v1', '/deals', [
            'methods' => 'GET',
            'callback' => [$this, 'apiListDeals'],
            'permission_callback' => [$this, 'checkAdminPermission'],
        ]);

        register_rest_route('pc-za-whatsapp-crm/v1', '/webhook/whatsapp', [
            'methods' => 'POST',
            'callback' => [$this, 'apiWhatsAppWebhook'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function checkAdminPermission(\WP_REST_Request $request): bool {
        return current_user_can('manage_woocommerce') || current_user_can('manage_options');
    }

    public function apiCreateConsent(\WP_REST_Request $request): \WP_REST_Response {
        $params = $request->get_json_params();
        $user = sanitize_text_field($params['user'] ?? '');
        $pii = sanitize_text_field($params['pii'] ?? '');

        if ($user === '' || $pii === '') {
            return new \WP_REST_Response(['error' => 'user and pii required'], 400);
        }

        $consent = \PcZaWhatsappCrm\PopiaConsent::create($user, $pii, $this->fernetKey);
        $this->store->saveConsent($consent);

        return new \WP_REST_Response($consent->toArray(), 201);
    }

    public function apiGetConsent(\WP_REST_Request $request): \WP_REST_Response {
        $id = $request->get_param('id');
        $consent = $this->store->findConsentById($id);

        if (!$consent) {
            return new \WP_REST_Response(['error' => 'Not found'], 404);
        }

        return new \WP_REST_Response($consent->toArray());
    }

    public function apiOptOutConsent(\WP_REST_Request $request): \WP_REST_Response {
        $id = $request->get_param('id');
        $consent = $this->store->findConsentById($id);

        if (!$consent) {
            return new \WP_REST_Response(['error' => 'Not found'], 404);
        }

        $optedOut = $consent->optOut();
        $this->store->saveConsent($optedOut);

        return new \WP_REST_Response($optedOut->toArray());
    }

    public function apiListMessages(\WP_REST_Request $request): \WP_REST_Response {
        $limit = min(max((int)$request->get_param('limit'), 1), 200);
        $offset = max((int)$request->get_param('offset'), 0);
        $status = $request->get_param('status') ?: null;

        $messages = $this->store->listMessages($limit, $offset, $status);
        return new \WP_REST_Response(['messages' => $messages]);
    }

    public function apiListDeals(\WP_REST_Request $request): \WP_REST_Response {
        $limit = min(max((int)$request->get_param('limit'), 1), 200);
        $offset = max((int)$request->get_param('offset'), 0);

        $deals = $this->store->listDeals($limit, $offset);
        $total = $this->store->getDealTotal();

        return new \WP_REST_Response(['deals' => $deals, 'total_cents' => $total]);
    }

    public function apiWhatsAppWebhook(\WP_REST_Request $request): \WP_REST_Response {
        $body = $request->get_body_params();
        $entry = $body['entry'] ?? [];

        foreach ($entry as $item) {
            $changes = $item['changes'] ?? [];
            foreach ($changes as $change) {
                $value = $change['value'] ?? [];
                $messages = $value['messages'] ?? [];

                foreach ($messages as $msg) {
                    $waId = $msg['id'] ?? '';
                    $from = $msg['from'] ?? '';
                    $timestamp = (int)($msg['timestamp'] ?? time());
                    $text = $msg['text']['body'] ?? '';
                    $type = $msg['type'] ?? 'text';

                    $bodyText = $type === 'text' ? $text : "[{$type}]";

                    $consent = $this->store->findConsentByPhone($from);
                    $consentId = $consent?->getId();

                    $this->store->saveMessage($waId, $bodyText, $from, get_option('pc_za_whatsapp_crm_phone_number', ''), $timestamp, 'received', $consentId);
                }
            }
        }

        return new \WP_REST_Response(['status' => 'ok']);
    }

    public function handleNewOrder(\WC_Order $order): void {
        $this->syncOrderToCrm($order);
    }

    public function handleOrderStatusChange(int $orderId, string $oldStatus, string $newStatus, \WC_Order $order): void {
        $this->syncOrderToCrm($order);
    }

    private function syncOrderToCrm(\WC_Order $order): void {
        $orderId = $order->get_id();
        $status = $order->get_status();
        $total = $order->get_total();
        $totalCents = (int)round($total * 100);

        $payload = [
            'order_id' => $orderId,
            'status' => $status,
            'total' => $total,
            'currency' => $order->get_currency(),
            'billing' => [
                'phone' => $order->get_billing_phone(),
                'email' => $order->get_billing_email(),
            ],
        ];

        $this->store->saveWooWebhook($orderId, $status, $totalCents, json_encode($payload));

        $phone = $order->get_billing_phone();
        if ($phone) {
            $consent = $this->store->findConsentByPhone($phone);
            if ($consent && !$consent->isOptedOut()) {
                $dealName = "Order #{$orderId}";
                $existingDeals = $this->store->listDeals(100, 0);
                $dealExists = false;
                foreach ($existingDeals as $deal) {
                    if (strpos($deal['name'], "Order #{$orderId}") !== false) {
                        $dealExists = true;
                        break;
                    }
                }
                if (!$dealExists) {
                    $this->store->createDeal($dealName, $totalCents, $consent->getId());
                }
            }
        }
    }

    public function renderConsentForm(): string {
        ob_start();
        ?>
        <form id="pc-za-consent-form" class="pc-za-form">
            <p><label>Email or Name<br><input type="text" name="user" required></label></p>
            <p><label>Phone Number (with country code)<br><input type="tel" name="pii" placeholder="+27821234567" required></label></p>
            <p><button type="submit">Subscribe to WhatsApp Updates</button></p>
            <div id="pc-za-consent-result"></div>
        </form>
        <script>
        document.getElementById('pc-za-consent-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const res = await fetch('<?php echo esc_url(rest_url('pc-za-whatsapp-crm/v1/consent')); ?>', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ user: fd.get('user'), pii: fd.get('pii') })
            });
            const data = await res.json();
            document.getElementById('pc-za-consent-result').textContent = res.ok ? 'Consent recorded!' : 'Error: ' + (data.error || 'Unknown');
        });
        </script>
        <?php
        return ob_get_clean();
    }

    public function renderInbox(): string {
        if (!$this->checkAdminPermission(new \WP_REST_Request())) {
            return '<p>Insufficient permissions.</p>';
        }
        $messages = $this->store->listMessages(50, 0);
        ob_start();
        ?>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr><th>ID</th><th>WA ID</th><th>From</th><th>Body</th><th>Status</th><th>Time</th></tr></thead>
            <tbody>
            <?php foreach ($messages as $m): ?>
                <tr>
                    <td><?php echo esc_html($m['id']); ?></td>
                    <td><code><?php echo esc_html(substr($m['wa_id'], 0, 12)); ?></code></td>
                    <td><?php echo esc_html($m['from_number']); ?></td>
                    <td><?php echo esc_html(substr($m['body'], 0, 80)); ?></td>
                    <td><span class="pc-za-badge pc-za-badge-<?php echo esc_attr($m['status']); ?>"><?php echo esc_html($m['status']); ?></span></td>
                    <td><?php echo date('Y-m-d H:i:s', $m['timestamp']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <style>.pc-za-badge{padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600}.pc-za-badge-received{background:#1e3a8a;color:#93c5fd}.pc-za-badge-read{background:#78350f;color:#fde68a}.pc-za-badge-replied{background:#14532d;color:#86efac}</style>
        <?php
        return ob_get_clean();
    }

    public function renderDeals(): string {
        if (!$this->checkAdminPermission(new \WP_REST_Request())) {
            return '<p>Insufficient permissions.</p>';
        }
        $deals = $this->store->listDeals(50, 0);
        $total = $this->store->getDealTotal();
        ob_start();
        ?>
        <div class="pc-za-deals-summary">Total Pipeline: R<?php echo number_format($total / 100, 2); ?></div>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr><th>ID</th><th>Name</th><th>Stage</th><th>Amount</th><th>Contact</th></tr></thead>
            <tbody>
            <?php foreach ($deals as $d): ?>
                <tr>
                    <td><?php echo esc_html($d['id']); ?></td>
                    <td><?php echo esc_html($d['name']); ?></td>
                    <td><span class="pc-za-badge pc-za-badge-<?php echo esc_attr($d['stage']); ?>"><?php echo esc_html($d['stage']); ?></span></td>
                    <td>R<?php echo number_format($d['amount_cents'] / 100, 2); ?></td>
                    <td><?php echo $d['contact_id'] ? '<code>' . esc_html(substr($d['contact_id'], 0, 8)) . '</code>' : '-'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        return ob_get_clean();
    }

    public function enqueueAssets(): void {
        wp_enqueue_style('pc-za-whatsapp-crm', PC_ZA_WHATSAPP_CRM_PLUGIN_URL . 'assets/style.css', [], PC_ZA_WHATSAPP_CRM_VERSION);
        wp_enqueue_script('pc-za-whatsapp-crm', PC_ZA_WHATSAPP_CRM_PLUGIN_URL . 'assets/script.js', [], PC_ZA_WHATSAPP_CRM_VERSION, true);
        wp_localize_script('pc-za-whatsapp-crm', 'pcZaCrm', [
            'restUrl' => rest_url('pc-za-whatsapp-crm/v1'),
            'nonce' => wp_create_nonce('wp_rest'),
        ]);
    }

    public function addAdminMenu(): void {
        add_menu_page(
            'WhatsApp CRM',
            'WhatsApp CRM',
            'manage_woocommerce',
            'pc-za-whatsapp-crm',
            [$this, 'renderAdminPage'],
            'dashicons-editor-chat',
            56
        );
        add_submenu_page(
            'pc-za-whatsapp-crm',
            'Settings',
            'Settings',
            'manage_options',
            'pc-za-whatsapp-crm-settings',
            [$this, 'renderSettingsPage']
        );
    }

    public function renderAdminPage(): void {
        $tab = $_GET['tab'] ?? 'inbox';
        ?>
        <div class="wrap">
            <h1>PC ZA WhatsApp CRM</h1>
            <nav class="nav-tab-wrapper">
                <a class="nav-tab <?php echo $tab === 'inbox' ? 'nav-tab-active' : ''; ?>" href="?page=pc-za-whatsapp-crm&tab=inbox">Shared Inbox</a>
                <a class="nav-tab <?php echo $tab === 'deals' ? 'nav-tab-active' : ''; ?>" href="?page=pc-za-whatsapp-crm&tab=deals">Deal Pipeline</a>
                <a class="nav-tab <?php echo $tab === 'consents' ? 'nav-tab-active' : ''; ?>" href="?page=pc-za-whatsapp-crm&tab=consents">Consents</a>
            </nav>
            <div class="pc-za-admin-content">
                <?php
                if ($tab === 'inbox') echo $this->renderInbox();
                elseif ($tab === 'deals') echo $this->renderDeals();
                elseif ($tab === 'consents') echo $this->renderConsentsTable();
                ?>
            </div>
        </div>
        <?php
    }

    public function renderConsentsTable(): string {
        $consents = $this->store->listConsents(100, 0);
        ob_start();
        ?>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr><th>ID</th><th>User</th><th>Consented</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($consents as $c): ?>
                <tr>
                    <td><code><?php echo esc_html(substr($c->getId(), 0, 8)); ?></code></td>
                    <td><?php echo esc_html($c->getUser()); ?></td>
                    <td><?php echo date('Y-m-d H:i:s', $c->getConsentedAt()); ?></td>
                    <td><?php echo $c->isOptedOut() ? '<span class="pc-za-badge pc-za-badge-opted_out">Opted Out</span>' : '<span class="pc-za-badge pc-za-badge-active">Active</span>'; ?></td>
                    <td><?php echo $c->isOptedOut() ? '-' : '<button class="button button-small pc-za-optout" data-id="' . esc_attr($c->getId()) . '">Opt Out</button>'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <script>
        document.querySelectorAll('.pc-za-optout').forEach(btn => {
            btn.addEventListener('click', async () => {
                if (!confirm('Opt out this consent?')) return;
                const id = btn.dataset.id;
                const res = await fetch('<?php echo esc_url(rest_url('pc-za-whatsapp-crm/v1/consent/')); ?>' + id + '/opt-out', { method: 'POST' });
                if (res.ok) location.reload();
            });
        });
        </script>
        <?php
        return ob_get_clean();
    }

    public function renderSettingsPage(): void {
        if (isset($_POST['pc_za_whatsapp_crm_save'])) {
            check_admin_referer('pc_za_whatsapp_crm_settings');
            update_option('pc_za_whatsapp_crm_phone_number', sanitize_text_field($_POST['phone_number'] ?? ''));
            update_option('pc_za_whatsapp_crm_webhook_verify_token', sanitize_text_field($_POST['webhook_verify_token'] ?? ''));
            echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
        }
        ?>
        <div class="wrap">
            <h1>WhatsApp CRM Settings</h1>
            <form method="post" action="">
                <?php wp_nonce_field('pc_za_whatsapp_crm_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="phone_number">WhatsApp Business Phone Number</label></th>
                        <td><input type="tel" name="phone_number" id="phone_number" value="<?php echo esc_attr(get_option('pc_za_whatsapp_crm_phone_number', '')); ?>" class="regular-text" placeholder="+27600123456"></td>
                    </tr>
                    <tr>
                        <th><label for="webhook_verify_token">Webhook Verify Token</label></th>
                        <td><input type="text" name="webhook_verify_token" id="webhook_verify_token" value="<?php echo esc_attr(get_option('pc_za_whatsapp_crm_webhook_verify_token', '')); ?>" class="regular-text"></td>
                    </tr>
                </table>
                <p class="submit"><button type="submit" name="pc_za_whatsapp_crm_save" class="button button-primary">Save Changes</button></p>
            </form>
        </div>
        <?php
    }

    public function registerSettings(): void {
        register_setting('pc_za_whatsapp_crm', 'pc_za_whatsapp_crm_phone_number');
        register_setting('pc_za_whatsapp_crm', 'pc_za_whatsapp_crm_webhook_verify_token');
        register_setting('pc_za_whatsapp_crm', 'pc_za_whatsapp_crm_fernet_key');
    }

    private static function createDatabaseTables(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $tables = [
            "{$wpdb->prefix}pc_za_popia_consents" => "
                CREATE TABLE IF NOT EXISTS `{$wpdb->prefix}pc_za_popia_consents` (
                    `id` CHAR(36) NOT NULL PRIMARY KEY,
                    `user` VARCHAR(255) NOT NULL,
                    `consented_at` BIGINT NOT NULL,
                    `encrypted_pii` TEXT NOT NULL,
                    `blind_index` CHAR(64) NOT NULL,
                    `opted_out_at` BIGINT DEFAULT NULL,
                    UNIQUE KEY `idx_blind_index` (`blind_index`)
                ) $charset_collate;
            ",
            "{$wpdb->prefix}pc_za_whats_messages" => "
                CREATE TABLE IF NOT EXISTS `{$wpdb->prefix}pc_za_whats_messages` (
                    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `wa_id` VARCHAR(255) NOT NULL,
                    `body` TEXT NOT NULL,
                    `from_number` VARCHAR(50) NOT NULL,
                    `to_number` VARCHAR(50) NOT NULL,
                    `timestamp` BIGINT NOT NULL,
                    `status` VARCHAR(20) NOT NULL DEFAULT 'received',
                    `consent_id` CHAR(36) DEFAULT NULL,
                    `created_at` BIGINT NOT NULL DEFAULT (UNIX_TIMESTAMP()),
                    KEY `idx_consent` (`consent_id`),
                    KEY `idx_status` (`status`)
                ) $charset_collate;
            ",
            "{$wpdb->prefix}pc_za_deals" => "
                CREATE TABLE IF NOT EXISTS `{$wpdb->prefix}pc_za_deals` (
                    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `name` VARCHAR(255) NOT NULL,
                    `stage` VARCHAR(50) NOT NULL DEFAULT 'new',
                    `amount_cents` BIGINT NOT NULL DEFAULT 0,
                    `contact_id` CHAR(36) DEFAULT NULL,
                    `created_at` BIGINT NOT NULL DEFAULT (UNIX_TIMESTAMP()),
                    `updated_at` BIGINT NOT NULL DEFAULT (UNIX_TIMESTAMP()),
                    KEY `idx_contact` (`contact_id`)
                ) $charset_collate;
            ",
            "{$wpdb->prefix}pc_za_woo_webhooks" => "
                CREATE TABLE IF NOT EXISTS `{$wpdb->prefix}pc_za_woo_webhooks` (
                    `id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `order_id` BIGINT NOT NULL,
                    `status` VARCHAR(50) NOT NULL,
                    `total_cents` BIGINT NOT NULL,
                    `payload_json` TEXT NOT NULL,
                    `received_at` BIGINT NOT NULL DEFAULT (UNIX_TIMESTAMP()),
                    UNIQUE KEY `idx_order_id` (`order_id`)
                ) $charset_collate;
            ",
        ];

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach ($tables as $table => $sql) {
            dbDelta($sql);
        }
    }

    private static function generateFernetKey(): string {
        $bytes = random_bytes(32);
        return base64_encode($bytes);
    }

    public static function getInstance(): ?self {
        return self::$instance;
    }

    public function getStore(): \PcZaWhatsappCrm\CrmStore {
        return $this->store;
    }
}

namespace PcZaWhatsappCrm;

class Autoloader {
    public static function register(): void {
        spl_autoload_register([self::class, 'load']);
    }

    public static function load(string $class): void {
        $prefix = 'PcZaWhatsappCrm\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = PC_ZA_WHATSAPP_CRM_PLUGIN_DIR . 'src/' . str_replace('\\', '/', $relative) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
}

Autoloader::register();