<?php
/** Optional athlete profile fields. No schema migration, identity lookup, SMS or public read endpoint. */
if (!defined('ABSPATH')) { exit; }
class WSM_Athlete_Profile_Fields {
    public static function normalize($body) {
        $result=array();
        foreach(array('national_id','gender','address','birth_date') as $field){
            if(!array_key_exists($field,$body))continue;
            if(!is_string($body[$field]))return new WP_Error('wsm_registration_profile_invalid','اطلاعات اختیاری باید متن معتبر باشد.',array('status'=>400));
            $value=trim($body[$field]);
            if($field==='national_id'){
                $value=strtr($value,array('۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'));
                if($value!==''&&!preg_match('/\A[0-9]{10}\z/D',$value))return new WP_Error('wsm_athlete_national_id_invalid','کد ملی اختیاری است؛ در صورت واردکردن باید دقیقاً ۱۰ رقم باشد.',array('status'=>400));
            }elseif($field==='gender'){
                if(!in_array($value,array('','male','female','other','unspecified'),true))return new WP_Error('wsm_registration_gender_invalid','جنسیت انتخاب‌شده معتبر نیست.',array('status'=>400));
            }elseif($field==='address'){
                if(strlen($value)>4000||mb_strlen($value)>1000)return new WP_Error('wsm_registration_address_invalid','نشانی نباید بیشتر از ۱۰۰۰ نویسه باشد.',array('status'=>400));
                if($value!=='')$value=sanitize_textarea_field($value);
            }elseif($value!==''){
                $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Tehran')))->format('Y-m-d');
                if(!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/D',$value,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||$value<'1900-01-01'||$value>$today)return new WP_Error('wsm_registration_birth_date_invalid','تاریخ تولد معتبر و غیرآینده انتخاب کنید.',array('status'=>400));
            }
            $result[$field]=$value;
        }
        return $result;
    }
    /** Per-member non-autoload option, analogous to existing avatar links. Include wp_options in full DB backups. */
    public static function national_id($member_id) {
        if((int)$member_id<1)return '';
        $value=get_option('wsm_club_member_national_id_'.(int)$member_id,null);
        // An explicit blank is authoritative: never resurrect an older portal profile value.
        if($value!==null)return is_string($value)&&preg_match('/\A[0-9]{10}\z/D',$value)?$value:'';
        if(function_exists('get_posts')&&function_exists('get_post_meta')){
            $entries=get_posts(array('post_type'=>'wsm_portal_entry','post_status'=>'private','numberposts'=>1,'meta_key'=>'athlete_id','meta_value'=>(int)$member_id,'s'=>'profile','search_columns'=>array('post_title'),'orderby'=>'ID','order'=>'DESC'));
            foreach($entries as $entry){$d=get_post_meta($entry->ID,'_entry',true);$legacy=is_array($d)&&($d['kind']??'')==='profile'?($d['data']['national_id']??''):'';if(is_string($legacy)&&preg_match('/\A[0-9]{10}\z/D',$legacy))return $legacy;}
        }
        return '';
    }
    public static function store_national_id($member_id,$value) {
        if((int)$member_id<1||!is_string($value)||($value!==''&&!preg_match('/\A[0-9]{10}\z/D',$value)))return false;
        $name='wsm_club_member_national_id_'.(int)$member_id;
        if(get_option($name,null)===$value)return true;
        update_option($name,$value,false);
        return get_option($name,null)===$value;
    }
}
