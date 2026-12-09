<?php
/** Strict shared validation for manager-selected raffle winners; no persistence. */
if (!defined('ABSPATH')) { exit; }
class WSM_Raffle_Manual_Selection {
    public static function requested($body) {
        // Only omission means random. A present but empty/null/malformed selection
        // must fail validation, never commit a draw with different intent.
        return is_array($body) && (array_key_exists('winner_member_ids',$body) || array_key_exists('manual_reason',$body));
    }
    public static function validate($ids,$eligible,$count,$reason) {
        if (!is_array($ids) || array_values($ids)!==$ids || !is_int($count) || $count<1 || $count>3 || count($ids)!==$count) {
            return new WP_Error('wsm_raffle_manual_count','همهٔ برندگان را به‌ترتیب رتبه انتخاب کنید.',array('status'=>400));
        }
        if (!is_string($reason) || !preg_match('//u',$reason)) { return new WP_Error('wsm_raffle_manual_reason','دلیل انتخاب دستی معتبر نیست.',array('status'=>400)); }
        $length=preg_match_all('/./us',trim($reason),$unused);
        if ($length<5 || $length>500) { return new WP_Error('wsm_raffle_manual_reason','دلیل انتخاب دستی باید ۵ تا ۵۰۰ نویسه باشد.',array('status'=>400)); }
        $allowed=array_map('strval',$eligible);$result=array();
        foreach ($ids as $id) {
            if ((!is_int($id)&&!is_string($id)) || !preg_match('/^[1-9][0-9]*$/D',(string)$id) || (string)(int)$id!==(string)$id || !in_array((string)$id,$allowed,true)) {
                return new WP_Error('wsm_raffle_manual_ineligible','ورزشکار انتخاب‌شده اکنون واجد شرایط نیست.',array('status'=>409));
            }
            $id=(int)$id;
            if (in_array($id,$result,true)) { return new WP_Error('wsm_raffle_manual_duplicate','هر ورزشکار فقط یک‌بار می‌تواند برنده باشد.',array('status'=>400)); }
            $result[]=$id;
        }
        return $result;
    }
}
