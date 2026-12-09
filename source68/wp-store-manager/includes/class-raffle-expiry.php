<?php
/** Pure calendar-month policy shared by raffle issuers; no database or network effects. */
if (!defined('ABSPATH')) { exit; }
class WSM_Raffle_Expiry {
    public static function expiry_date($mode,$months,$today,$timezone) {
        if (!is_string($mode)||!in_array($mode,array('months','permanent'),true)) {
            return new WP_Error('wsm_raffle_expiry_invalid','حالت اعتبار کوپن معتبر نیست.');
        }
        if ($mode==='permanent') { return ''; }
        if (!is_scalar($months)||is_bool($months)||!is_numeric($months)||!is_finite((float)$months)||(float)$months<1||(float)$months>60||floor((float)$months)!==(float)$months) {
            return new WP_Error('wsm_raffle_expiry_invalid','اعتبار کوپن باید عدد صحیح بین ۱ و ۶۰ ماه باشد.');
        }
        try {
            if (!is_string($today)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$today)) { throw new InvalidArgumentException('date'); }
            $start=new DateTimeImmutable($today,$timezone);
            if ($start->format('Y-m-d')!==$today) { throw new InvalidArgumentException('date'); }
            $target=$start->modify('first day of this month')->modify('+'.(int)$months.' months');
            return $target->setDate((int)$target->format('Y'),(int)$target->format('n'),min((int)$start->format('j'),(int)$target->format('t')))->format('Y-m-d');
        } catch (Throwable $e) {
            return new WP_Error('wsm_raffle_expiry_invalid','محاسبهٔ تاریخ انقضای کوپن انجام نشد.');
        }
    }
}
