<?php
if (!defined('ABSPATH')) {
    exit;
}

$gsps = Google_Sheet_Price_Sync::get_instance();
$is_pro = $gsps->is_pro();

// ✅ دریافت و رمزگشایی لینک
$encrypted_url = get_option('gsps_sheet_url', '');
$sheet_url = !empty($encrypted_url) ? $gsps->decrypt($encrypted_url) : '';

$auto_sync = get_option('gsps_auto_sync_enabled', '1');
$last_sync = get_option('gsps_last_sync', '');
$logs = get_option('gsps_sync_logs', array());
$logs = array_reverse($logs);

$license_status = get_option('gsps_license_status', 'free');
$license_data = json_decode(get_option('gsps_license_data', '{}'), true);

// بررسی دسترسی سوپروایزر
$is_supervisor = current_user_can('manage_options') && (get_current_user_id() == 1 || current_user_can('activate_plugins'));

// ✅ ذخیره تنظیمات با رمزنگاری
if (isset($_POST['gsps_save_settings']) && check_admin_referer('gsps_settings')) {
    if (!$is_supervisor) {
        echo '<div class="notice notice-error"><p>⛔ شما دسترسی لازم برای تغییر تنظیمات را ندارید.</p></div>';
    } else {
        // اعتبارسنجی URL
        $new_sheet_url = sanitize_text_field($_POST['gsps_sheet_url']);

        // بررسی فرمت URL
        if (!empty($new_sheet_url) && !filter_var($new_sheet_url, FILTER_VALIDATE_URL)) {
            echo '<div class="notice notice-error"><p>❌ لینک وارد شده معتبر نیست!</p></div>';
        } elseif (!empty($new_sheet_url) && strpos($new_sheet_url, 'docs.google.com/spreadsheets') === false) {
            echo '<div class="notice notice-error"><p>❌ لینک باید از Google Sheets باشد!</p></div>';
        } else {
            // ✅ رمزنگاری و ذخیره لینک
            $encrypted_url = $gsps->encrypt($new_sheet_url);
            update_option('gsps_sheet_url', $encrypted_url);

            // ذخیره سایر تنظیمات
            update_option('gsps_auto_sync_enabled', isset($_POST['gsps_auto_sync_enabled']) ? '1' : '0');
            update_option('gsps_sync_interval', intval($_POST['gsps_sync_interval']));

            if ($is_pro) {
                $batch_size = intval($_POST['gsps_batch_size']);
                // محدود کردن به محدوده مجاز
                $batch_size = max(50, min(500, $batch_size));
                update_option('gsps_batch_size', $batch_size);
            }

            // بروزرسانی زمان‌بندی کرون
            $gsps->schedule_sync();

            echo '<div class="notice notice-success"><p>✅ تنظیمات با موفقیت ذخیره شد!</p></div>';

            // به‌روزرسانی متغیرها برای نمایش
            $sheet_url = $new_sheet_url;
            $auto_sync = get_option('gsps_auto_sync_enabled', '1');
        }
    }
}
?>

<div class="wrap gsps-wrap">
    <div class="gsps-header <?php echo $is_pro ? 'gsps-header-pro' : ''; ?>">
        <h1>
            <span class="gsps-icon">📊</span>
            اتوپرایس؛ همگام‌سازی قیمت با گوگل شیت
            <?php if ($is_pro): ?>
                <span class="gsps-pro-badge">⭐ حرفه‌ای</span>
            <?php else: ?>
                <span class="gsps-free-badge">🆓 رایگان</span>
            <?php endif; ?>
        </h1>
        <p class="gsps-subtitle">بروزرسانی خودکار و امن قیمت محصولات از گوگل شیت</p>
    </div>

    <div class="gsps-container">

        <!-- کارت تنظیمات -->
        <?php if ($is_supervisor): ?>
            <div class="gsps-card gsps-settings-card">
                <div class="gsps-card-header">
                    <h2>⚙️ تنظیمات</h2>
                    <?php if (!empty($encrypted_url)): ?>
                        <span class="gsps-encrypted-badge" title="لینک شما با رمزنگاری AES-256 محافظت می‌شود">🔐 رمزنگاری شده</span>
                    <?php endif; ?>
                </div>
                <div class="gsps-card-body">
                    <form method="post" action="">
                        <?php wp_nonce_field('gsps_settings'); ?>

                        <div class="gsps-form-group">
                            <label for="gsps_sheet_url">
                                <strong>🔗 لینک گوگل شیت</strong>
                                <span class="gsps-required">*</span>
                            </label>
                            <input type="url" id="gsps_sheet_url" name="gsps_sheet_url" class="gsps-input"
                                value="<?php echo esc_attr($sheet_url); ?>"
                                placeholder="https://docs.google.com/spreadsheets/d/..." required>
                            <p class="gsps-help-text">
                                🔒 لینک شما با رمزنگاری <strong>AES-256-CBC</strong> در دیتابیس ذخیره می‌شود.
                                <br>
                                📌 شیت باید به صورت <strong>Public</strong> باشد (Anyone with the link).
                                <br>
                                <a href="https://docs.google.com/spreadsheets/d/1YKTcvZCqoo3HgKhkVrFLG4q9cuTNtUqI4PxBILJWWfU/edit?usp=sharing"
                                    target="_blank" style="color: #2271b1; text-decoration: none;">
                                    📄 مشاهده فایل نمونه
                                </a>
                            </p>
                        </div>

                        <div class="gsps-form-group">
                            <label class="gsps-checkbox-label">
                                <input type="checkbox" name="gsps_auto_sync_enabled" value="1" <?php checked($auto_sync, '1'); ?>>
                                <span>🔄 فعال‌سازی همگام‌سازی خودکار</span>
                            </label>
                            <p class="gsps-help-text">
                                با فعال کردن این گزینه، قیمت‌ها به صورت خودکار در بازه زمانی تعیین شده به‌روزرسانی می‌شوند.
                            </p>
                        </div>

                        <div class="gsps-form-group">
                            <label for="gsps_sync_interval">
                                <strong>⏱️ فاصله زمانی به‌روزرسانی</strong>
                            </label>
                            <select id="gsps_sync_interval" name="gsps_sync_interval" class="gsps-input">
                                <option value="5" <?php selected(get_option('gsps_sync_interval', '30'), '5'); ?>>⚡ هر 5 دقیقه (توصیه نمی‌شود)</option>
                                <option value="10" <?php selected(get_option('gsps_sync_interval', '30'), '10'); ?>>هر 10 دقیقه</option>
                                <option value="15" <?php selected(get_option('gsps_sync_interval', '30'), '15'); ?>>هر 15 دقیقه</option>
                                <option value="30" <?php selected(get_option('gsps_sync_interval', '30'), '30'); ?>>✅ هر 30 دقیقه (پیشنهادی)</option>
                                <option value="60" <?php selected(get_option('gsps_sync_interval', '30'), '60'); ?>>هر 1 ساعت</option>
                                <option value="120" <?php selected(get_option('gsps_sync_interval', '30'), '120'); ?>>هر 2 ساعت</option>
                                <option value="360" <?php selected(get_option('gsps_sync_interval', '30'), '360'); ?>>هر 6 ساعت</option>
                                <option value="720" <?php selected(get_option('gsps_sync_interval', '30'), '720'); ?>>هر 12 ساعت</option>
                                <option value="1440" <?php selected(get_option('gsps_sync_interval', '30'), '1440'); ?>>هر 24 ساعت</option>
                            </select>
                            <p class="gsps-help-text">
                                💡 برای سرورهای با ترافیک بالا، فاصله زمانی بیشتر توصیه می‌شود.
                            </p>
                        </div>

                        <?php if ($is_pro): ?>
                            <div class="gsps-form-group">
                                <label for="gsps_batch_size">
                                    <strong>📦 تعداد محصولات در هر دسته</strong>
                                </label>
                                <input type="number" id="gsps_batch_size" name="gsps_batch_size" class="gsps-input"
                                    value="<?php echo esc_attr(get_option('gsps_batch_size', 200)); ?>"
                                    min="50" max="500" step="10">
                                <p class="gsps-help-text">
                                    ⚙️ برای سرورهای قوی‌تر: <strong>300-500</strong> | سرورهای متوسط: <strong>200</strong> | سرورهای ضعیف: <strong>50-100</strong>
                                </p>
                            </div>
                        <?php endif; ?>

                        <div class="gsps-form-actions">
                            <button type="submit" name="gsps_save_settings" class="button button-primary gsps-button-save">
                                💾 ذخیره تنظیمات
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="gsps-card gsps-settings-card">
                <div class="gsps-card-body">
                    <div class="gsps-no-access">
                        <h3>⚠️ دسترسی محدود</h3>
                        <p>شما دسترسی لازم برای تغییر تنظیمات را ندارید.</p>
                        <p>فقط <strong>سوپروایزر سایت</strong> می‌تواند تنظیمات را ویرایش کند.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- کارت همگام‌سازی دستی -->
        <div class="gsps-card gsps-sync-card">
            <div class="gsps-card-header">
                <h2>🔄 همگام‌سازی دستی</h2>
            </div>
            <div class="gsps-card-body">
                <?php if ($last_sync): ?>
                    <div class="gsps-last-sync">
                        <span class="gsps-last-sync-label">⏰ آخرین همگام‌سازی:</span>
                        <span class="gsps-last-sync-time"><?php echo esc_html($last_sync); ?></span>
                    </div>
                <?php endif; ?>

                <button type="button" id="gsps-manual-sync-btn" class="button button-primary gsps-button-sync">
                    <span class="gsps-sync-icon">🔄</span>
                    <span class="gsps-sync-text">همگام‌سازی اکنون</span>
                </button>
                <button type="button" id="gsps-preview-sync-btn" class="button button-secondary" style="margin-right: 10px; padding: 12px 24px; font-weight: 600;">
                    <span style="font-size: 16px;">👁️</span>
                    <span>پیش‌نمایش تغییرات</span>
                </button>
                <button type="button" id="gsps-export-products-btn" class="button button-secondary" style="margin-right: 10px; padding: 12px 24px; font-weight: 600;">
                    <span style="font-size: 16px;">📥</span>
                    <span>Export محصولات به CSV</span>
                </button>

                <div id="gsps-sync-result" class="gsps-sync-result" style="display:none;"></div>
            </div>
        </div>

        <!-- کارت راهنما -->
        <div class="gsps-card gsps-info-card">
            <div class="gsps-card-header">
                <h2>📖 راهنمای استفاده</h2>
            </div>
            <div class="gsps-card-body">
                <div class="gsps-info-section">
                    <h3>📋 ساختار گوگل شیت (نسخه 1.5.0)</h3>
                    <div class="gsps-warning-box">
                        <strong>⚠️ توجه مهم:</strong> ترتیب ستون‌ها باید دقیقاً مطابق جدول زیر باشد. تغییر ترتیب باعث خطا می‌شود!
                    </div>
                    <div class="gsps-table-wrapper">
                        <table class="gsps-info-table">
                            <thead>
                                <tr>
                                    <th>ستون</th>
                                    <th>نام فیلد</th>
                                    <th>وضعیت</th>
                                    <th>توضیحات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>A</strong></td>
                                    <td>SKU</td>
                                    <td><span class="gsps-badge-required">الزامی</span></td>
                                    <td>کد شناسه یکتا محصول</td>
                                </tr>
                                <tr>
                                    <td><strong>B</strong></td>
                                    <td>نام محصول</td>
                                    <td><span class="gsps-badge-optional">اختیاری</span></td>
                                    <td>نام محصول برای مرجع (فقط برای مشاهده)</td>
                                </tr>
                                <tr>
                                    <td><strong>C</strong></td>
                                    <td>مدیریت موجودی</td>
                                    <td><span class="gsps-badge-required">الزامی</span></td>
                                    <td><strong>TRUE</strong> یا <strong>FALSE</strong> - فعال/غیرفعال کردن مدیریت موجودی</td>
                                </tr>
                                <tr>
                                    <td><strong>D</strong></td>
                                    <td>موجودی</td>
                                    <td><span class="gsps-badge-optional">اختیاری</span></td>
                                    <td>تعداد موجودی انبار (فقط اگر ستون C برابر TRUE باشد)</td>
                                </tr>
                                <tr>
                                    <td><strong>E</strong></td>
                                    <td>قیمت معمولی</td>
                                    <td><span class="gsps-badge-required">الزامی</span></td>
                                    <td>قیمت اصلی محصول به تومان</td>
                                </tr>
                                <tr>
                                    <td><strong>F</strong></td>
                                    <td>قیمت ویژه</td>
                                    <td><span class="gsps-badge-optional">اختیاری</span></td>
                                    <td>قیمت تخفیف‌دار (خالی = بدون تخفیف)</td>
                                </tr>
                                <tr>
                                    <td><strong>G</strong></td>
                                    <td>رنگ</td>
                                    <td><span class="gsps-badge-optional">اختیاری</span></td>
                                    <td>رنگ محصول (فقط برای محصولات متغیر)</td>
                                </tr>
                                <tr>
                                    <td><strong>H</strong></td>
                                    <td>سایز</td>
                                    <td><span class="gsps-badge-optional">اختیاری</span></td>
                                    <td>سایز محصول (فقط برای محصولات متغیر)</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="gsps-note">
                        💡 <strong>نکته:</strong> فقط SKU، مدیریت موجودی و قیمت معمولی الزامی هستند.
                    </p>
                </div>

                <div class="gsps-info-section">
                    <h3>🎨 محصولات متغیر (Variable Products)</h3>
                    <div class="gsps-highlight-box">
                        <p><strong>✨ قابلیت جدید نسخه 1.5.0:</strong> آپدیت خودکار رنگ و سایز برای محصولات متغیر!</p>
                        <ul class="gsps-info-list">
                            <li>اگر محصول در ووکامرس از نوع <strong>متغیر</strong> باشد</li>
                            <li>و ویژگی‌های <strong>رنگ</strong> یا <strong>سایز</strong> را داشته باشد</li>
                            <li>و در گوگل شیت مقدار برای رنگ یا سایز وارد شده باشد</li>
                            <li>➡️ ویژگی‌های محصول به صورت خودکار آپدیت می‌شود</li>
                        </ul>
                        <p><strong>⚠️ نکته:</strong> اگر محصول متغیر نیست یا ویژگی‌های رنگ/سایز ندارد، هیچ اتفاقی نمی‌افتد.</p>
                    </div>
                </div>

                <div class="gsps-info-section">
                    <h3>⚡ نحوه کار سیستم</h3>
                    <ul class="gsps-info-list">
                        <li>🔍 پلاگین با استفاده از <strong>SKU</strong> (ستون A)، محصولات را پیدا می‌کند</li>
                        <li>☑️ <strong>مدیریت موجودی (ستون C):</strong> اگر TRUE باشد، تیک "مدیریت موجودی" زده می‌شود</li>
                        <li>📦 <strong>موجودی (ستون D):</strong> تعداد موجودی تنظیم می‌شود (فقط اگر C=TRUE)</li>
                        <li>💰 قیمت اصلی از ستون <strong>E</strong> خوانده می‌شود</li>
                        <li>🏷️ قیمت ویژه از ستون <strong>F</strong> خوانده می‌شود (اختیاری)</li>
                        <li>🎨 <strong>رنگ (ستون G):</strong> آپدیت ویژگی رنگ برای محصولات متغیر</li>
                        <li>📏 <strong>سایز (ستون H):</strong> آپدیت ویژگی سایز برای محصولات متغیر</li>
                        <li>✅ <strong>سلول خالی:</strong> مقادیر فعلی محصول حفظ می‌شوند</li>
                        <li>🗑️ اگر قیمت ویژه <code>"حذف"</code> یا <code>"-"</code> باشد، قیمت ویژه حذف می‌شود</li>
                        <li>📦 اگر موجودی <code>"0"</code> باشد، محصول ناموجود می‌شود</li>
                        <li>🔄 همگام‌سازی خودکار با فاصله زمانی دلخواه (5 دقیقه تا 24 ساعت)</li>
                        <li>⚡ پردازش دسته‌ای برای سرعت بیشتر و کاهش بار سرور</li>
                        <li>🔐 رمزنگاری لینک گوگل شیت با استاندارد <strong>AES-256-CBC</strong></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- کارت لاگ‌ها -->
        <div class="gsps-card gsps-logs-card">
            <div class="gsps-card-header">
                <h2>📝 گزارش فعالیت‌ها</h2>
                <button type="button" id="gsps-clear-logs-btn" class="button button-small">
                    🗑️ پاک کردن لاگ‌ها
                </button>
            </div>
            <div class="gsps-card-body">
                <?php if (empty($logs)): ?>
                    <div class="gsps-no-logs">
                        <p>ℹ️ هیچ گزارشی موجود نیست.</p>
                    </div>
                <?php else: ?>
                    <div class="gsps-logs-container">
                        <?php foreach ($logs as $log): ?>
                            <div class="gsps-log-item gsps-log-<?php echo esc_attr($log['type']); ?>">
                                <span class="gsps-log-time"><?php echo esc_html($log['time']); ?></span>
                                <span class="gsps-log-icon">
                                    <?php
                                    if ($log['type'] === 'success')
                                        echo '✅';
                                    elseif ($log['type'] === 'error')
                                        echo '❌';
                                    elseif ($log['type'] === 'warning')
                                        echo '⚠️';
                                    else
                                        echo 'ℹ️';
                                    ?>
                                </span>
                                <span class="gsps-log-message"><?php echo esc_html($log['message']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- فوتر -->
        <div class="gsps-footer">
            <p>تهیه شده با <span class="gsps-heart">❤️</span> توسط <strong><a
                        href="https://www.zhaket.com/" target="_blank">ژاکت</a></strong></p>
            <p class="gsps-version">نسخه <?php echo GSPS_VERSION; ?> | رمزنگاری AES-256-CBC 🔐 | تاریخ شمسی ✨ | محصولات متغیر 🎨</p>
        </div>
    </div>
</div>

<style>
    .gsps-encrypted-badge {
        display: inline-block;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 4px 12px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: 600;
        cursor: help;
    }

    .gsps-warning-box {
        background: #fff3cd;
        border-left: 4px solid #ffc107;
        padding: 12px 16px;
        margin: 16px 0;
        border-radius: 4px;
    }

    .gsps-highlight-box {
        background: linear-gradient(135deg, #667eea15 0%, #764ba215 100%);
        border-left: 4px solid #667eea;
        padding: 16px;
        margin: 16px 0;
        border-radius: 8px;
    }

    .gsps-highlight-box p {
        margin: 8px 0;
    }

    .gsps-highlight-box strong {
        color: #667eea;
    }

    .gsps-table-wrapper {
        overflow-x: auto;
        margin: 16px 0;
    }

    .gsps-info-table {
        width: 100%;
        border-collapse: collapse;
        background: white;
        border-radius: 8px;
        overflow: hidden;
    }

    .gsps-info-table thead {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
    }

    .gsps-info-table th,
    .gsps-info-table td {
        padding: 12px;
        text-align: right;
        border-bottom: 1px solid #e0e0e0;
    }

    .gsps-info-table tbody tr:hover {
        background: #f8f9fa;
    }

    .gsps-badge-required {
        background: #dc3545;
        color: white;
        padding: 2px 8px;
        border-radius: 4px;
        font-size: 11px;
        font-weight: 600;
    }

    .gsps-badge-optional {
        background: #6c757d;
        color: white;
        padding: 2px 8px;
        border-radius: 4px;
        font-size: 11px;
        font-weight: 600;
    }

    .gsps-code-block {
        background: #2d2d2d;
        color: #f8f8f2;
        padding: 16px;
        border-radius: 8px;
        overflow-x: auto;
        margin: 12px 0;
        font-family: 'Courier New', monospace;
        direction: ltr;
        text-align: left;
    }

    .gsps-note {
        background: #e7f3ff;
        border-left: 4px solid #2196F3;
        padding: 12px;
        margin: 12px 0;
        border-radius: 4px;
    }

    .gsps-no-access {
        text-align: center;
        padding: 40px 20px;
    }

    .gsps-no-access h3 {
        color: #dc3545;
        font-size: 20px;
        margin-bottom: 16px;
    }
</style>