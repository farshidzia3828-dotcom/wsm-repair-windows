<?php
/** Jalali inclusive weight for the smart raffle. */
final class WSM_Raffle_Weight {
    private static function date($s) {
        if (!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s)) throw new InvalidArgumentException('invalid date');
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s,new DateTimeZone('UTC'));
        if (!$d || $d->format('Y-m-d')!==$s) throw new InvalidArgumentException('invalid date');
        return $d;
    }
    private static function jalali(DateTimeImmutable $d) {
        return wsm_gregorian_to_jalali((int)$d->format('Y'),(int)$d->format('n'),(int)$d->format('j'));
    }
    public static function weight(array $rows,$reference,$last_win=null) {
        $asof=self::date($reference);$intervals=[];
        foreach($rows as $r){$start=self::date($r['start_date']);$end=self::date($r['end_date']);if($end<$start)throw new InvalidArgumentException('reversed interval');if($start>$asof)continue;$intervals[]=[$start,$end];}
        usort($intervals,function($a,$b){return $a[0]<=>$b[0];});
        $chains=[];foreach($intervals as $r){$i=count($chains)-1;if($i<0 || $r[0]>$chains[$i][1]->modify('+4 days')){$chains[]=$r;}elseif($r[1]>$chains[$i][1]){$chains[$i][1]=$r[1];}}
        if(!$chains)throw new InvalidArgumentException('no membership intervals');$chain=$chains[count($chains)-1];
        if($chain[1]<$asof)throw new InvalidArgumentException('reference outside active coverage; policy required');
        $start=$chain[0];if($last_win!==null){$win=self::date($last_win);if($win>$asof)throw new InvalidArgumentException('future last win');if($win>$start)$start=$win;}
        [$sy,$sm,$sd]=self::jalali($start);[$ey,$em,$ed]=self::jalali($asof);
        // Discover the length of the target Jalali month through the plugin's Gregorian-to-Jalali converter.
        $last_day=$ed; $probe=$asof;
        for ($i=0;$i<31;$i++) { $next=$probe->modify('+1 day'); $j=self::jalali($next); if ($j[0]!==$ey || $j[1]!==$em) break; $last_day=$j[2]; $probe=$next; }
        $anniversary=min($sd,$last_day);
        $months=($ey-$sy)*12+$em-$sm-($ed<$anniversary?1:0);
        // Owner examples explicitly count the starting month as one chance.
        return max(1,min(24,$months+1));
    }
    public static function choose_ticket(array $weights,int $ticket) {
        $total=0;foreach($weights as $id=>$weight){if(!is_int($weight)||$weight<1||$weight>24)throw new InvalidArgumentException('invalid weight');if($total>PHP_INT_MAX-$weight)throw new OverflowException('sum overflow');$total+=$weight;}
        if($ticket<1||$ticket>$total)throw new InvalidArgumentException('ticket outside pool');
        $sum=0;foreach($weights as $id=>$weight){$sum+=$weight;if($ticket<=$sum)return $id;}
        throw new LogicException('unreachable');
    }
}
