(function($) {
    'use strict';

    $(document).ready(function() {
        
        // دکمه همگام‌سازی دستی
        $('#gsps-manual-sync-btn').on('click', function() {
            const $btn = $(this);
            const $result = $('#gsps-sync-result');
            
            $btn.addClass('syncing');
            $btn.html('<span class="gsps-sync-icon">🔄</span> در حال همگام‌سازی...');
            $btn.prop('disabled', true);
            
            $result.hide().removeClass('success error');
            
            $.ajax({
                url: gsps_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'gsps_manual_sync',
                    nonce: gsps_ajax.nonce
                },
                success: function(response) {
                    $btn.removeClass('syncing');
                    $btn.html('<span class="gsps-sync-icon">🔄</span> همگام‌سازی اکنون');
                    $btn.prop('disabled', false);
                    
                    if (response.success) {
                        $result
                            .addClass('success')
                            .html('✅ ' + response.data.message)
                            .fadeIn();
                        
                        setTimeout(function() {
                            location.reload();
                        }, 2000);
                    } else {
                        $result
                            .addClass('error')
                            .html('❌ ' + (response.data.message || response.data))
                            .fadeIn();
                    }
                },
                error: function(xhr, status, error) {
                    $btn.removeClass('syncing');
                    $btn.html('<span class="gsps-sync-icon">🔄</span> همگام‌سازی اکنون');
                    $btn.prop('disabled', false);
                    
                    $result
                        .addClass('error')
                        .html('❌ خطا در برقراری ارتباط با سرور')
                        .fadeIn();
                }
            });
        });
        
        // دکمه پاک کردن لاگ‌ها
        $('#gsps-clear-logs-btn').on('click', function() {
            if (!confirm('آیا مطمئن هستید که می‌خواهید تمام لاگ‌ها را پاک کنید؟')) {
                return;
            }
            
            const $btn = $(this);
            $btn.prop('disabled', true);
            
            $.ajax({
                url: gsps_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'gsps_clear_logs',
                    nonce: gsps_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        location.reload();
                    } else {
                        alert('خطا در پاک کردن لاگ‌ها');
                        $btn.prop('disabled', false);
                    }
                },
                error: function() {
                    alert('خطا در برقراری ارتباط با سرور');
                    $btn.prop('disabled', false);
                }
            });
        });
        
        // دکمه Export محصولات به CSV
        $('#gsps-export-products-btn').on('click', function() {
            const $btn = $(this);
            
            // غیرفعال کردن دکمه
            $btn.prop('disabled', true);
            $btn.html('<span style="font-size: 16px;">⏳</span> در حال آماده‌سازی...');
            
            // ایجاد فرم مخفی برای دانلود
            const form = $('<form>', {
                'method': 'POST',
                'action': gsps_ajax.ajax_url
            }).append(
                $('<input>', {
                    'type': 'hidden',
                    'name': 'action',
                    'value': 'gsps_export_products'
                }),
                $('<input>', {
                    'type': 'hidden',
                    'name': 'nonce',
                    'value': gsps_ajax.nonce
                })
            );
            
            // اضافه کردن فرم به body و submit
            $('body').append(form);
            form.submit();
            form.remove();
            
            // فعال کردن دوباره دکمه بعد از 2 ثانیه
            setTimeout(function() {
                $btn.prop('disabled', false);
                $btn.html('<span style="font-size: 16px;">📥</span> <span>Export محصولات به CSV</span>');
            }, 2000);
        });
        
        // فرم فعال‌سازی لایسنس
        $('#gsps-activate-form').on('submit', function(e) {
            e.preventDefault();
            
            const $form = $(this);
            const $result = $('#gsps-license-result');
            const $submitBtn = $form.find('button[type="submit"]');
            
            const licenseKey = $('#license_key').val().trim();
            const phone = $('#license_phone').val().trim();
            
            if (!licenseKey || !phone) {
                $result
                    .removeClass('success')
                    .addClass('error')
                    .html('❌ لطفاً تمام فیلدها را پر کنید')
                    .fadeIn();
                return;
            }
            
            $submitBtn.prop('disabled', true).text('در حال بررسی...');
            $result.hide();
            
            $.ajax({
                url: gsps_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'gsps_activate_license',
                    nonce: gsps_ajax.nonce,
                    license_key: licenseKey,
                    phone: phone
                },
                success: function(response) {
                    $submitBtn.prop('disabled', false).text('🔓 فعال‌سازی لایسنس');
                    
                    if (response.success) {
                        $result
                            .removeClass('error')
                            .addClass('success')
                            .html('✅ ' + response.data.message)
                            .fadeIn();
                        
                        setTimeout(function() {
                            location.reload();
                        }, 1500);
                    } else {
                        $result
                            .removeClass('success')
                            .addClass('error')
                            .html('❌ ' + (response.data || 'خطا در فعال‌سازی'))
                            .fadeIn();
                    }
                },
                error: function() {
                    $submitBtn.prop('disabled', false).text('🔓 فعال‌سازی لایسنس');
                    $result
                        .removeClass('success')
                        .addClass('error')
                        .html('❌ خطا در برقراری ارتباط با سرور')
                        .fadeIn();
                }
            });
        });
        
        // دکمه غیرفعال کردن لایسنس
        $('#gsps-deactivate-license-btn').on('click', function() {
            if (!confirm('آیا مطمئن هستید که می‌خواهید لایسنس را غیرفعال کنید؟')) {
                return;
            }
            
            const $btn = $(this);
            $btn.prop('disabled', true).text('در حال غیرفعال‌سازی...');
            
            $.ajax({
                url: gsps_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'gsps_deactivate_license',
                    nonce: gsps_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        alert('✅ لایسنس غیرفعال شد');
                        location.reload();
                    } else {
                        alert('❌ ' + (response.data || 'خطا در غیرفعال‌سازی'));
                        $btn.prop('disabled', false).text('❌ غیرفعال کردن لایسنس');
                    }
                },
                error: function() {
                    alert('❌ خطا در برقراری ارتباط با سرور');
                    $btn.prop('disabled', false).text('❌ غیرفعال کردن لایسنس');
                }
            });
        });
        
        // دکمه درخواست انتقال لایسنس
        $('#gsps-transfer-license-btn').on('click', function() {
            if (!confirm('آیا می‌خواهید درخواست انتقال لایسنس به دامین دیگر را ثبت کنید؟\n\nتوجه: این درخواست نیاز به تأیید مدیر دارد.')) {
                return;
            }
            
            const $btn = $(this);
            $btn.prop('disabled', true).text('در حال ثبت درخواست...');
            
            $.ajax({
                url: gsps_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'gsps_transfer_license',
                    nonce: gsps_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        alert('✅ ' + response.data.message);
                        $btn.prop('disabled', false).text('🔄 درخواست انتقال لایسنس');
                    } else {
                        alert('❌ ' + (response.data || 'خطا در ثبت درخواست'));
                        $btn.prop('disabled', false).text('🔄 درخواست انتقال لایسنس');
                    }
                },
                error: function() {
                    alert('❌ خطا در برقراری ارتباط با سرور');
                    $btn.prop('disabled', false).text('🔄 درخواست انتقال لایسنس');
                }
            });
        });
        
        // اعتبارسنجی فرم تنظیمات
        $('form[action=""]').on('submit', function(e) {
            const sheetUrl = $('#gsps_sheet_url').val().trim();
            
            if (sheetUrl === '') {
                e.preventDefault();
                alert('لطفاً لینک گوگل شیت را وارد کنید');
                $('#gsps_sheet_url').focus();
                return false;
            }
            
            if (!sheetUrl.includes('docs.google.com/spreadsheets')) {
                e.preventDefault();
                alert('لینک وارد شده معتبر نیست. لطفاً لینک گوگل شیت را به درستی وارد کنید');
                $('#gsps_sheet_url').focus();
                return false;
            }
        });
        
        // فرمت کد لایسنس (UUID)
        $('#license_key').on('input', function() {
            let val = $(this).val().replace(/[^a-f0-9-]/gi, '').toLowerCase();
            $(this).val(val);
        });
        
        // فرمت شماره تلفن
        $('#license_phone').on('input', function() {
            let val = $(this).val().replace(/[^0-9]/g, '');
            if (val.length > 11) {
                val = val.substr(0, 11);
            }
            $(this).val(val);
        });
        
    });
    
})(jQuery);