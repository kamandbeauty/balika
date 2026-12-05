<?php
if (!defined('ABSPATH')) exit;

final class Bale_Order_Notifier_License {
    private const TRIAL = 'bon_commercial_trial_started';
    private const KEY = 'bon_commercial_license';
    private const AUDIENCE = 'balika-commercial';

    public static function site() {
        return untrailingslashit(home_url('/'));
    }

    public static function verify($license) {
        if (!is_string($license) || strlen($license)>4096 || !defined('BON_LICENSE_PUBLIC_KEY') || !function_exists('openssl_verify')) return false;
        $parts=explode('.',$license);
        if (count($parts)!==2) return false;
        $payload=base64_decode(strtr($parts[0],'-_','+/'),true);
        $signature=base64_decode(strtr($parts[1],'-_','+/'),true);
        if (!$payload || !$signature || openssl_verify($payload,$signature,BON_LICENSE_PUBLIC_KEY,OPENSSL_ALGO_SHA256)!==1) return false;
        $claims=json_decode($payload,true);
        return is_array($claims) && ($claims['product']??null)===self::AUDIENCE
            && ($claims['site']??null)===self::site()
            && is_int($claims['expires']??null) && $claims['expires']>time();
    }

    public static function activate() {
        add_option(self::TRIAL,time(),'','no');
    }

    private static function trial_end() {
        $started=(int)get_option(self::TRIAL,0);
        return $started>0 && $started<=time() ? $started+7*DAY_IN_SECONDS : 0;
    }

    public static function allowed() {
        return self::verify(get_option(self::KEY,'')) || time()<self::trial_end();
    }

    public static function register() {
        add_action('admin_menu',static function () {
            add_menu_page('مجوز بالیکا','مجوز بالیکا','manage_options','balika-license',[self::class,'screen'],'dashicons-lock');
        });
        add_action('admin_post_bon_save_license',[self::class,'save']);
    }

    public static function save() {
        if (!current_user_can('manage_options')) wp_die('دسترسی مجاز نیست.', '', ['response'=>403]);
        check_admin_referer('bon_save_license');
        $value=$_POST['license']??'';
        $license=is_string($value) ? trim(wp_unslash($value)) : '';
        $ok=self::verify($license);
        if ($ok) {
            update_option(self::KEY,$license,false);
            $ok=get_option(self::KEY,'')===$license;
        }
        wp_safe_redirect(add_query_arg(['page'=>'balika-license','saved'=>$ok?'1':'0'],admin_url('admin.php')));
        exit;
    }

    public static function screen() {
        if (!current_user_can('manage_options')) return;
        $paid=self::verify(get_option(self::KEY,''));
        $left=max(0,self::trial_end()-time());
        echo '<div class="wrap" dir="rtl"><h1>مجوز بالیکا</h1><p>'.esc_html($paid?'مجوز خرید فعال است.':($left?'آزمایشی فعال • '.ceil($left/DAY_IN_SECONDS).' روز باقی‌مانده':'دوره آزمایشی پایان یافته است. برای ادامه، مجوز خرید را وارد کنید.')).'</p>';
        echo '<p>نشانی ثبت مجوز: <code>'.esc_html(self::site()).'</code></p>';
        if (isset($_GET['saved'])) echo '<p>'.esc_html($_GET['saved']==='1'?'مجوز ذخیره شد.':'مجوز معتبر نیست یا ذخیره نشد.').'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="bon_save_license">';
        wp_nonce_field('bon_save_license');
        echo '<label for="bon-license-key">کلید مجوز</label><textarea id="bon-license-key" name="license" maxlength="4096" rows="4" class="large-text" dir="ltr" required></textarea>';
        submit_button('فعال‌سازی مجوز');
        echo '</form></div>';
    }
}
