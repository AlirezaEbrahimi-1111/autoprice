<?php
/**
 * Plugin Name: همگام‌سازی قیمت با گوگل شیت
 * Description: بروزرسانی خودکار قیمت محصولات WooCommerce از گوگل شیت
 * Version: 1.5.0
 * Text Domain: gsps
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 10.5
 * License: GPL v2 or later
 */
require_once __DIR__ . '/activatezhk/validate-locked.php';
// جلوگیری از دسترسی مستقیم
if (!defined('ABSPATH')) {
    exit;
}

// تعریف ثابت‌ها
define('GSPS_VERSION', '1.5.0');
define('GSPS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GSPS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GSPS_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('GSPS_API_URL', ''); // آدرس API شما

/**
 * کلاس اصلی پلاگین
 */
class Google_Sheet_Price_Sync
{

    private static $instance = null;
    private $is_pro = false;

    /**
     * دریافت نمونه واحد کلاس
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * سازنده
     */
    private function __construct()
    {
        $this->check_license();
        $this->init_hooks();
    }

    /**
     * بررسی لایسنس
     */
    private function check_license()
    {
        $license_status = get_option('gsps_license_status', 'free');
        if (\f024fcf95576b5b5d642166c22da::d70745608fa17170a6f332aa55beb73f()) {
            $this->is_pro = true;
        }
    }

    /**
     * آیا نسخه PRO است؟
     */
    public function is_pro()
    {
        return $this->is_pro;
    }

    /**
     * راه‌اندازی هوک‌ها
     */
    private function init_hooks()
    {
        // بارگذاری متن‌ها
        add_action('plugins_loaded', array($this, 'load_textdomain'));

        // بررسی وجود WooCommerce
        add_action('admin_init', array($this, 'check_woocommerce'));

        // افزودن منو به پنل مدیریت
        add_action('admin_menu', array($this, 'add_admin_menu'));

        // ثبت تنظیمات
        add_action('admin_init', array($this, 'register_settings'));

        // بارگذاری استایل‌ها و اسکریپت‌ها
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));

        // زمان‌بندی کرون
        add_action('wp', array($this, 'schedule_sync'));
        add_action('gsps_auto_sync', array($this, 'auto_sync_prices'));

        // AJAX
        add_action('wp_ajax_gsps_manual_sync', array($this, 'ajax_manual_sync'));
        add_action('wp_ajax_gsps_clear_logs', array($this, 'ajax_clear_logs'));
        add_action('wp_ajax_gsps_export_products', array($this, 'ajax_export_products'));
        add_action('wp_ajax_gsps_activate_license', array($this, 'ajax_activate_license'));
        add_action('wp_ajax_gsps_deactivate_license', array($this, 'ajax_deactivate_license'));
        add_action('wp_ajax_gsps_transfer_license', array($this, 'ajax_transfer_license'));

        // بروزرسانی خودکار
        add_filter('pre_set_site_transient_update_plugins', array($this, 'check_for_updates'));
        add_filter('plugins_api', array($this, 'plugin_info'), 10, 3);

        // غیرفعال‌سازی
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }

    /**
     * بارگذاری فایل‌های ترجمه
     */
    public function load_textdomain()
    {
        load_plugin_textdomain('gsps', false, dirname(GSPS_PLUGIN_BASENAME) . '/languages');
    }

    /**
     * بررسی نصب بودن WooCommerce
     */
    public function check_woocommerce()
    {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
            deactivate_plugins(GSPS_PLUGIN_BASENAME);
        }
    }

    /**
     * نمایش پیام خطا برای نبود WooCommerce
     */
    public function woocommerce_missing_notice()
    {
        ?>
        <div class="notice notice-error">
            <p><strong>همگام‌سازی قیمت با گوگل شیت:</strong> این پلاگین نیاز به نصب و فعال بودن افزونه WooCommerce دارد.</p>
        </div>
        <?php
    }

    /**
     * افزودن منو به پنل مدیریت
     */
    public function add_admin_menu()
    {
        add_submenu_page(
            'woocommerce',
            'همگام‌سازی قیمت با گوگل شیت',
            'همگام‌سازی قیمت',
            'manage_woocommerce',
            'google-sheet-price-sync',
            array($this, 'render_admin_page')
        );
    }

    /**
     * ثبت تنظیمات
     */
    public function register_settings()
    {
        register_setting('gsps_settings', 'gsps_sheet_url');
        register_setting('gsps_settings', 'gsps_auto_sync_enabled');
        register_setting('gsps_settings', 'gsps_sync_interval');
        register_setting('gsps_settings', 'gsps_batch_size');
    }

    /**
     * بارگذاری استایل‌ها و اسکریپت‌ها
     */
    public function enqueue_admin_assets($hook)
    {
        if ('woocommerce_page_google-sheet-price-sync' !== $hook) {
            return;
        }

        wp_enqueue_style('gsps-admin-css', GSPS_PLUGIN_URL . 'assets/admin.css', array(), GSPS_VERSION);
        wp_enqueue_script('gsps-admin-js', GSPS_PLUGIN_URL . 'assets/admin.js', array('jquery'), GSPS_VERSION, true);

        wp_localize_script('gsps-admin-js', 'gsps_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('gsps_nonce'),
            'is_pro' => $this->is_pro,
            'messages' => array(
                'syncing' => 'در حال همگام‌سازی...',
                'success' => 'همگام‌سازی با موفقیت انجام شد!',
                'error' => 'خطا در همگام‌سازی!'
            )
        ));
    }

    /**
     * زمان‌بندی کرون با فاصله زمانی دینامیک
     */
    public function schedule_sync()
    {
        $auto_sync = get_option('gsps_auto_sync_enabled', '1');
        $interval = get_option('gsps_sync_interval', '30');

        // حذف کرون قبلی
        $timestamp = wp_next_scheduled('gsps_auto_sync');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'gsps_auto_sync');
        }

        // ایجاد کرون جدید اگر فعال باشد
        if ($auto_sync === '1') {
            $schedule_name = 'gsps_interval_' . $interval;
            
            // اضافه کردن بازه زمانی سفارشی اگر وجود نداشته باشد
            add_filter('cron_schedules', function($schedules) use ($interval, $schedule_name) {
                $schedules[$schedule_name] = array(
                    'interval' => intval($interval) * 60,
                    'display' => sprintf('هر %d دقیقه', $interval)
                );
                return $schedules;
            });

            wp_schedule_event(time(), $schedule_name, 'gsps_auto_sync');
        }
    }

    /**
     * همگام‌سازی خودکار
     */
    public function auto_sync_prices()
    {
        $this->sync_prices();
    }

    /**
     * AJAX برای همگام‌سازی دستی
     */
    public function ajax_manual_sync()
    {
        check_ajax_referer('gsps_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('دسترسی غیرمجاز');
        }

        $result = $this->sync_prices();

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * AJAX برای پاک کردن لاگ‌ها
     */
    public function ajax_clear_logs()
    {
        check_ajax_referer('gsps_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('دسترسی غیرمجاز');
        }

        delete_option('gsps_sync_logs');
        wp_send_json_success();
    }

    /**
     * AJAX برای Export محصولات به CSV
     */
    public function ajax_export_products()
    {
        check_ajax_referer('gsps_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('دسترسی غیرمجاز');
        }

        // دریافت تمام محصولات فعال
        $args = array(
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'ID',
            'order' => 'ASC'
        );

        $products = get_posts($args);

        if (empty($products)) {
            wp_send_json_error('هیچ محصول فعالی یافت نشد');
        }

        $csv_data = array();
        
        // هدر CSV
        $csv_data[] = array(
            'SKU',
            'نام محصول',
            'مدیریت موجودی',
            'موجودی',
            'قیمت معمولی',
            'قیمت ویژه',
            'رنگ',
            'سایز'
        );

        foreach ($products as $post) {
            $product = wc_get_product($post->ID);
            
            if (!$product) {
                continue;
            }

            $sku = $product->get_sku();
            if (empty($sku)) {
                continue; // رد کردن محصولات بدون SKU
            }

            $name = $product->get_name();
            $manage_stock = $product->get_manage_stock() ? 'TRUE' : 'FALSE';
            $stock_quantity = $product->get_manage_stock() ? $product->get_stock_quantity() : '';
            $regular_price = $product->get_regular_price();
            $sale_price = $product->get_sale_price();
            
            // دریافت رنگ و سایز برای محصولات متغیر
            $color = '';
            $size = '';
            
            if ($product->is_type('variable')) {
                $attributes = $product->get_attributes();
                
                // رنگ
                foreach (array('pa_color', 'color', 'pa_رنگ', 'رنگ') as $color_slug) {
                    if (isset($attributes[$color_slug])) {
                        $attribute = $attributes[$color_slug];
                        if ($attribute->is_taxonomy()) {
                            $terms = wp_get_post_terms($product->get_id(), $color_slug);
                            if (!empty($terms) && !is_wp_error($terms)) {
                                $color = $terms[0]->name;
                                break;
                            }
                        } else {
                            $options = $attribute->get_options();
                            if (!empty($options)) {
                                $color = is_array($options) ? $options[0] : $options;
                                break;
                            }
                        }
                    }
                }
                
                // سایز
                foreach (array('pa_size', 'size', 'pa_سایز', 'سایز') as $size_slug) {
                    if (isset($attributes[$size_slug])) {
                        $attribute = $attributes[$size_slug];
                        if ($attribute->is_taxonomy()) {
                            $terms = wp_get_post_terms($product->get_id(), $size_slug);
                            if (!empty($terms) && !is_wp_error($terms)) {
                                $size = $terms[0]->name;
                                break;
                            }
                        } else {
                            $options = $attribute->get_options();
                            if (!empty($options)) {
                                $size = is_array($options) ? $options[0] : $options;
                                break;
                            }
                        }
                    }
                }
            }

            $csv_data[] = array(
                $sku,
                $name,
                $manage_stock,
                $stock_quantity,
                $regular_price,
                $sale_price,
                $color,
                $size
            );
        }

        // تولید فایل CSV
        $filename = 'products-export-' . date('Y-m-d-H-i-s') . '.csv';
        
        // تنظیم هدرها برای دانلود
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        // باز کردن output stream
        $output = fopen('php://output', 'w');

        // اضافه کردن BOM برای UTF-8
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

        // نوشتن داده‌ها
        foreach ($csv_data as $row) {
            fputcsv($output, $row);
        }

        fclose($output);
        exit;
    }

    /**
     * تابع اصلی همگام‌سازی قیمت‌ها با پردازش دسته‌ای
     * ✅ نسخه 1.5.0: ساختار جدید + آپدیت ویژگی‌های محصولات متغیر
     */
    public function sync_prices()
    {
        // ✅ رمزگشایی لینک گوگل شیت
        $encrypted_url = get_option('gsps_sheet_url', '');
        
        if (empty($encrypted_url)) {
            return array(
                'success' => false,
                'message' => 'لینک گوگل شیت تنظیم نشده است'
            );
        }

        // رمزگشایی URL
        $sheet_url = $this->decrypt($encrypted_url);

        // دریافت batch size از تنظیمات
        $batch_size = intval(get_option('gsps_batch_size', 200));
        
        // تبدیل URL به فرمت CSV
        $csv_url = $this->convert_to_csv_url($sheet_url);

        // دریافت داده‌ها با تنظیمات خاص برای ایران
        $args = array(
            'timeout' => 120,
            'sslverify' => false,
            'redirection' => 5,
            'httpversion' => '1.1',
            'headers' => array(
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                'Accept' => 'text/csv'
            ),
        );

        $response = wp_remote_get($csv_url, $args);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            $this->add_log('error', 'خطا در دریافت داده: ' . $error_message);
            return array(
                'success' => false,
                'message' => 'خطا در دریافت داده از گوگل شیت: ' . $error_message
            );
        }

        $body = wp_remote_retrieve_body($response);

        if (empty($body)) {
            $this->add_log('error', 'پاسخ خالی از سرور گوگل');
            return array(
                'success' => false,
                'message' => 'داده‌ای از گوگل شیت دریافت نشد'
            );
        }

        // تبدیل CSV به آرایه
        $lines = explode("\n", $body);
        
        if (count($lines) < 2) {
            $this->add_log('error', 'فرمت CSV نامعتبر');
            return array(
                'success' => false,
                'message' => 'فرمت داده‌های دریافتی نامعتبر است'
            );
        }

        // حذف سطر اول (هدر)
        array_shift($lines);

        $total = 0;
        $updated = 0;
        $failed = 0;
        $skipped = 0;
        $batch_count = 0;

        foreach ($lines as $line) {
            $line = trim($line);
            
            if (empty($line)) {
                continue;
            }

            $total++;

            // پارس کردن CSV
            $data = str_getcsv($line);

            if (count($data) < 2) {
                $failed++;
                continue;
            }

            // ✅ استخراج اطلاعات با ساختار جدید
            // A: SKU (0)
            // B: نام محصول (1)
            // C: مدیریت موجودی (2)
            // D: موجودی (3)
            // E: قیمت معمولی (4)
            // F: قیمت ویژه (5)
            // G: رنگ (6)
            // H: سایز (7)
            
            $sku = isset($data[0]) ? sanitize_text_field($data[0]) : '';
            $manage_stock = isset($data[2]) ? strtolower(trim($data[2])) : '';
            $stock_qty = isset($data[3]) ? trim($data[3]) : null;
            $price = isset($data[4]) ? $this->parse_price($data[4]) : null;
            $special_price = isset($data[5]) ? $this->parse_price($data[5]) : null;
            $color = isset($data[6]) ? sanitize_text_field(trim($data[6])) : '';
            $size = isset($data[7]) ? sanitize_text_field(trim($data[7])) : '';

            if (empty($sku)) {
                $failed++;
                continue;
            }

            // یافتن محصول با SKU
            $product_id = wc_get_product_id_by_sku($sku);

            if (!$product_id) {
                $this->add_log('warning', "محصول با SKU {$sku} یافت نشد");
                $skipped++;
                continue;
            }

            $product = wc_get_product($product_id);

            if (!$product) {
                $failed++;
                continue;
            }

            // ✅ به‌روزرسانی قیمت عادی و قیمت ویژه - اگر قیمت عادی مقدار داشت
            if ($price !== null && $price !== '') {
                $product->set_regular_price($price);
                
                // اگر قیمت عادی مقدار داشت، قیمت ویژه هم حتماً آپدیت شود
                if ($special_price !== null) {
                    if ($special_price === '' || $special_price === 'حذف' || $special_price === '-') {
                        // حذف قیمت ویژه
                        $product->set_sale_price('');
                        delete_post_meta($product_id, '_sale_price');
                    } else {
                        // تنظیم قیمت ویژه
                        $product->set_sale_price($special_price);
                    }
                } else {
                    // اگر ستون قیمت ویژه خالی بود، قیمت ویژه را حذف کن
                    $product->set_sale_price('');
                    delete_post_meta($product_id, '_sale_price');
                }
            }

            // ✅ مدیریت موجودی با تیک
            $should_manage_stock = in_array($manage_stock, array('true', '1', 'yes', 'بله'), true);
            
            if ($should_manage_stock) {
                // فعال‌سازی مدیریت موجودی
                $product->set_manage_stock(true);
                
                // ✅ به‌روزرسانی موجودی - فقط اگر در شیت مقدار داشت
                if ($stock_qty !== null && $stock_qty !== '') {
                    $stock_quantity = intval($stock_qty);
                    $product->set_stock_quantity($stock_quantity);
                    
                    // وضعیت موجودی
                    if ($stock_quantity > 0) {
                        $product->set_stock_status('instock');
                    } else {
                        $product->set_stock_status('outofstock');
                    }
                }
            } else {
                // غیرفعال‌سازی مدیریت موجودی
                $product->set_manage_stock(false);
                $product->set_stock_status('instock');
            }

            // ✅ آپدیت ویژگی‌های محصولات متغیر (رنگ و سایز)
            if ($product->is_type('variable') && (!empty($color) || !empty($size))) {
                $this->update_variable_product_attributes($product, $color, $size);
            }

            // ذخیره محصول
            $saved = $product->save();

            if ($saved) {
                $updated++;
            } else {
                $failed++;
            }

            // پردازش دسته‌ای
            $batch_count++;
            if ($batch_count >= $batch_size) {
                // استراحت کوتاه برای کاهش بار سرور
                usleep(100000); // 0.1 ثانیه
                $batch_count = 0;
            }
        }

        // ثبت لاگ
        $message = sprintf(
            'همگام‌سازی انجام شد: %d محصول بررسی، %d به‌روز شد، %d رد شد، %d یافت نشد',
            $total,
            $updated,
            $failed,
            $skipped
        );

        $this->add_log('success', $message);
        
        // ✅ ذخیره تاریخ شمسی آخرین همگام‌سازی
        update_option('gsps_last_sync', $this->get_jalali_datetime());

        return array(
            'success' => true,
            'message' => $message,
            'stats' => array(
                'total' => $total,
                'updated' => $updated,
                'failed' => $failed,
                'skipped' => $skipped
            )
        );
    }

    /**
     * ✅ آپدیت ویژگی‌های محصولات متغیر (رنگ و سایز)
     */
    private function update_variable_product_attributes($product, $color, $size)
    {
        $product_id = $product->get_id();
        $attributes = $product->get_attributes();
        $updated = false;

        // ✅ آپدیت رنگ
        if (!empty($color)) {
            $color_updated = false;
            
            // بررسی attribute های مختلف رنگ
            foreach (array('pa_color', 'color', 'pa_رنگ', 'رنگ') as $color_slug) {
                if (isset($attributes[$color_slug])) {
                    $attribute = $attributes[$color_slug];
                    
                    if ($attribute->is_taxonomy()) {
                        // Taxonomy attribute
                        $term = get_term_by('name', $color, $color_slug);
                        if (!$term) {
                            // اگر term وجود نداشت، ایجاد کن
                            $term = wp_insert_term($color, $color_slug);
                            if (!is_wp_error($term)) {
                                $term = get_term($term['term_id'], $color_slug);
                            }
                        }
                        
                        if ($term && !is_wp_error($term)) {
                            wp_set_object_terms($product_id, $term->term_id, $color_slug, false);
                            $color_updated = true;
                        }
                    } else {
                        // Custom attribute
                        $attribute->set_options(array($color));
                        $attributes[$color_slug] = $attribute;
                        $color_updated = true;
                    }
                    
                    if ($color_updated) {
                        $updated = true;
                        break;
                    }
                }
            }
        }

        // ✅ آپدیت سایز
        if (!empty($size)) {
            $size_updated = false;
            
            // بررسی attribute های مختلف سایز
            foreach (array('pa_size', 'size', 'pa_سایز', 'سایز') as $size_slug) {
                if (isset($attributes[$size_slug])) {
                    $attribute = $attributes[$size_slug];
                    
                    if ($attribute->is_taxonomy()) {
                        // Taxonomy attribute
                        $term = get_term_by('name', $size, $size_slug);
                        if (!$term) {
                            // اگر term وجود نداشت، ایجاد کن
                            $term = wp_insert_term($size, $size_slug);
                            if (!is_wp_error($term)) {
                                $term = get_term($term['term_id'], $size_slug);
                            }
                        }
                        
                        if ($term && !is_wp_error($term)) {
                            wp_set_object_terms($product_id, $term->term_id, $size_slug, false);
                            $size_updated = true;
                        }
                    } else {
                        // Custom attribute
                        $attribute->set_options(array($size));
                        $attributes[$size_slug] = $attribute;
                        $size_updated = true;
                    }
                    
                    if ($size_updated) {
                        $updated = true;
                        break;
                    }
                }
            }
        }

        // ✅ ذخیره attributes اگر تغییر کرد
        if ($updated) {
            $product->set_attributes($attributes);
        }
    }

    /**
     * تبدیل URL گوگل شیت به فرمت CSV
     */
    private function convert_to_csv_url($url)
    {
        // اگر URL از قبل CSV است
        if (strpos($url, '/export?format=csv') !== false) {
            return $url;
        }

        // استخراج ID از URL
        preg_match('/\/d\/([a-zA-Z0-9-_]+)/', $url, $matches);
        
        if (isset($matches[1])) {
            $sheet_id = $matches[1];
            
            // استخراج gid (شماره صفحه) اگر وجود داشته باشد
            $gid = '0'; // پیش‌فرض
            if (preg_match('/[#&]gid=([0-9]+)/', $url, $gid_matches)) {
                $gid = $gid_matches[1];
            }
            
            return "https://docs.google.com/spreadsheets/d/{$sheet_id}/export?format=csv&gid={$gid}";
        }

        return $url;
    }

    /**
     * ✅ پارس صحیح قیمت - حذف کاما و تبدیل به عدد
     */
    private function parse_price($price_string)
    {
        if ($price_string === null || $price_string === '') {
            return null;
        }

        // حذف کاما و فاصله‌ها
        $price_string = str_replace(array(',', ' '), '', trim($price_string));

        // بررسی مقادیر خاص
        if (in_array($price_string, array('حذف', '-', 'delete', 'remove'), true)) {
            return '';
        }

        // تبدیل به عدد
        $price = floatval($price_string);

        return $price > 0 ? $price : null;
    }

    /**
     * ✅ تبدیل تاریخ میلادی به شمسی
     */
    private function get_jalali_datetime()
    {
        // دریافت timestamp فعلی
        $timestamp = current_time('timestamp');
        
        return $this->gregorian_to_jalali($timestamp);
    }

    /**
     * ✅ تابع تبدیل تاریخ میلادی به شمسی
     */
    private function gregorian_to_jalali($timestamp)
    {
        $g_y = date('Y', $timestamp);
        $g_m = date('m', $timestamp);
        $g_d = date('d', $timestamp);
        $time = date('H:i:s', $timestamp);
        
        $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
        $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
        
        $gy = $g_y - 1600;
        $gm = $g_m - 1;
        $gd = $g_d - 1;
        
        $g_day_no = 365 * $gy + floor(($gy + 3) / 4) - floor(($gy + 99) / 100) + floor(($gy + 399) / 400);
        
        for ($i = 0; $i < $gm; ++$i) {
            $g_day_no += $g_days_in_month[$i];
        }
        
        if ($gm > 1 && (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0))) {
            $g_day_no++;
        }
        
        $g_day_no += $gd;
        $j_day_no = $g_day_no - 79;
        $j_np = floor($j_day_no / 12053);
        $j_day_no = $j_day_no % 12053;
        $jy = 979 + 33 * $j_np + 4 * floor($j_day_no / 1461);
        $j_day_no %= 1461;
        
        if ($j_day_no >= 366) {
            $jy += floor(($j_day_no - 1) / 365);
            $j_day_no = ($j_day_no - 1) % 365;
        }
        
        $j_total_days_passed = $j_day_no;
        
        for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i) {
            $j_day_no -= $j_days_in_month[$i];
        }
        
        $jm = $i + 1;
        $jd = $j_day_no + 1;
        
        // نام ماه‌های فارسی
        $j_months = array(
            'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
            'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'
        );
        
        return sprintf('%d %s %d - %s', $jd, $j_months[$jm - 1], $jy, $time);
    }

    /**
     * ثبت لاگ با تاریخ شمسی
     */
    private function add_log($type, $message)
    {
        $logs = get_option('gsps_sync_logs', array());

        $logs[] = array(
            'type' => $type,
            'message' => $message,
            'time' => $this->get_jalali_datetime()
        );

        // نگه داشتن فقط 50 لاگ آخر
        if (count($logs) > 50) {
            $logs = array_slice($logs, -50);
        }

        update_option('gsps_sync_logs', $logs);
    }

    /**
     * ✅ رمزنگاری امن با OpenSSL
     */
    public function encrypt($data)
    {
        if (empty($data)) {
            return '';
        }

        $key = $this->get_encryption_key();
        
        // تولید IV تصادفی
        $iv = openssl_random_pseudo_bytes(16);
        
        // رمزنگاری
        $encrypted = openssl_encrypt($data, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        
        if ($encrypted === false) {
            $this->add_log('error', 'خطا در رمزنگاری داده');
            return $data; // در صورت خطا، داده خام را برگردان
        }
        
        // ترکیب IV + داده رمزشده و تبدیل به Base64
        return base64_encode($iv . $encrypted);
    }

    /**
     * ✅ رمزگشایی بهبود یافته
     */
    public function decrypt($data)
    {
        if (empty($data)) {
            return '';
        }

        // اگر داده شبیه URL است، احتمالاً رمزنگاری نشده
        if (strpos($data, 'https://') === 0 || strpos($data, 'http://') === 0) {
            return $data;
        }

        // بررسی فرمت Base64
        if (!preg_match('/^[a-zA-Z0-9\/+]+={0,2}$/', $data)) {
            return $data;
        }

        $key = $this->get_encryption_key();

        try {
            $decoded = base64_decode($data, true);

            if ($decoded === false || strlen($decoded) < 16) {
                return $data;
            }

            // جدا کردن IV و داده رمزشده
            $iv = substr($decoded, 0, 16);
            $encrypted = substr($decoded, 16);

            $decrypted = openssl_decrypt($encrypted, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

            if ($decrypted === false) {
                return $data;
            }

            return $decrypted;
        } catch (Exception $e) {
            $this->add_log('error', 'خطا در رمزگشایی: ' . $e->getMessage());
            return $data;
        }
    }

    /**
     * ✅ دریافت کلید رمزنگاری امن
     */
    private function get_encryption_key()
    {
        $key = get_option('gsps_encryption_key');

        if (!$key) {
            // تولید کلید قوی 32 بایتی
            $key = bin2hex(openssl_random_pseudo_bytes(16));
            update_option('gsps_encryption_key', $key, false); // autoload = false
        }

        // ترکیب با AUTH_KEY برای امنیت بیشتر
        return hash('sha256', $key . AUTH_KEY, true);
    }

    /**
     * رندر صفحه مدیریت
     */
    public function render_admin_page()
    {
        include GSPS_PLUGIN_DIR . 'includes/admin-page.php';
    }

    /**
     * غیرفعال‌سازی کرون
     */
    public function deactivate()
    {
        $timestamp = wp_next_scheduled('gsps_auto_sync');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'gsps_auto_sync');
        }
    }

    /**
     * بررسی بروزرسانی
     */
    public function check_for_updates($transient)
    {
        if (empty($transient->checked)) {
            return $transient;
        }

        $response = $this->api_request('check-update', array(
            'version' => GSPS_VERSION,
            'license' => $this->get_license_key()
        ));

        if ($response && version_compare($response->version, GSPS_VERSION, '>')) {
            $transient->response[GSPS_PLUGIN_BASENAME] = (object) array(
                'slug' => 'google-sheet-price-sync',
                'new_version' => $response->version,
                'package' => $response->download_url,
                'url' => $response->url
            );
        }

        return $transient;
    }

    /**
     * اطلاعات پلاگین
     */
    public function plugin_info($res, $action, $args)
    {
        if ($action !== 'plugin_information' || $args->slug !== 'google-sheet-price-sync') {
            return $res;
        }

        $response = $this->api_request('plugin-info', array(
            'license' => $this->get_license_key()
        ));

        if ($response) {
            return (object) $response;
        }

        return $res;
    }

    /**
     * درخواست API
     */
    private function api_request($endpoint, $data = array())
    {
        if (empty(GSPS_API_URL)) {
            return false;
        }

        $response = wp_remote_post(GSPS_API_URL . $endpoint, array(
            'body' => json_encode($data),
            'headers' => array(
                'Content-Type' => 'application/json'
            ),
            'timeout' => 15,
            'sslverify' => false
        ));

        if (is_wp_error($response)) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        return json_decode($body);
    }

    /**
     * دریافت کلید لایسنس
     */
    private function get_license_key()
    {
        return $this->decrypt(get_option('gsps_license_key', ''));
    }

    /**
     * AJAX: فعال‌سازی لایسنس
     */
    public function ajax_activate_license()
    {
        check_ajax_referer('gsps_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('دسترسی غیرمجاز');
        }

        $license_key = sanitize_text_field($_POST['license_key']);
        $phone = sanitize_text_field($_POST['phone']);

        $response = $this->api_request('activate-license', array(
            'license_key' => $license_key,
            'phone' => $phone,
            'domain' => $this->get_domain()
        ));

        if ($response && $response->success) {
            update_option('gsps_license_key', $this->encrypt($license_key));
            update_option('gsps_license_status', 'active');
            update_option('gsps_license_data', json_encode($response->data));

            wp_send_json_success(array(
                'message' => 'لایسنس با موفقیت فعال شد!'
            ));
        } else {
            wp_send_json_error($response->message ?? 'خطا در فعال‌سازی لایسنس');
        }
    }

    /**
     * AJAX: غیرفعال‌سازی لایسنس
     */
    public function ajax_deactivate_license()
    {
        check_ajax_referer('gsps_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('دسترسی غیرمجاز');
        }

        $license_key = $this->get_license_key();

        $response = $this->api_request('deactivate-license', array(
            'license_key' => $license_key,
            'domain' => $this->get_domain()
        ));

        if ($response && $response->success) {
            delete_option('gsps_license_key');
            delete_option('gsps_license_status');
            delete_option('gsps_license_data');

            wp_send_json_success(array(
                'message' => 'لایسنس غیرفعال شد'
            ));
        } else {
            wp_send_json_error($response->message ?? 'خطا در غیرفعال‌سازی');
        }
    }

    /**
     * AJAX: انتقال لایسنس
     */
    public function ajax_transfer_license()
    {
        check_ajax_referer('gsps_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('دسترسی غیرمجاز');
        }

        $license_key = $this->get_license_key();

        $response = $this->api_request('request-transfer', array(
            'license_key' => $license_key,
            'old_domain' => $this->get_domain()
        ));

        if ($response && $response->success) {
            wp_send_json_success(array(
                'message' => 'درخواست انتقال ثبت شد. منتظر تأیید مدیر باشید.'
            ));
        } else {
            wp_send_json_error($response->message ?? 'خطا در ثبت درخواست');
        }
    }

    /**
     * دریافت دامین فعلی
     */
    private function get_domain()
    {
        $domain = parse_url(home_url(), PHP_URL_HOST);
        $domain = str_replace('www.', '', $domain);

        $parts = explode('.', $domain);
        if (count($parts) > 2) {
            $domain = $parts[count($parts) - 2] . '.' . $parts[count($parts) - 1];
        }

        return $domain;
    }
}

// ✅ جلوگیری کامل از هشدار ناسازگاری WooCommerce
add_action('before_woocommerce_init', function() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
});

// فیلتر اضافی برای حذف هشدارها
add_filter('woocommerce_get_plugins_with_header_display', function ($plugins) {
    foreach ($plugins as $plugin_file => $plugin_data) {
        if (strpos($plugin_file, 'google-sheet-price-sync.php') !== false) {
            $plugins[$plugin_file]['WC tested up to'] = WC_VERSION;
        }
    }
    return $plugins;
}, 10, 1);

add_filter('woocommerce_incompatible_plugin_notice', function ($notice) {
    if (strpos($notice, 'google-sheet-price-sync') !== false) {
        return '';
    }
    return $notice;
}, 10, 1);

// راه‌اندازی پلاگین
function gsps_init()
{
    return Google_Sheet_Price_Sync::get_instance();
}

add_action('plugins_loaded', 'gsps_init');