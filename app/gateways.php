<?php
declare(strict_types=1);
/** Protocol-only adapters. No live HTTP transport; caller must persist attempts before sending.
 * These functions do not mark orders paid. All outbound transport is injected. */
final class NwcmGateway {
    private const ZP_BASE='https://api.zarinpal.com/pg/v4/payment/';
    private const BP_BASE='https://bitpay.ir/payment/';
    public static function digits(mixed $v): ?string {
        if ((!is_int($v) && !is_string($v)) || !preg_match('/^[1-9][0-9]{0,30}$/D',(string)$v)) return null;
        return (string)$v;
    }
    public static function authority(mixed $v): ?string {
        return is_string($v)&&preg_match('/^[A-Za-z0-9]{36}$/D',$v)?$v:null;
    }
    private static function amount(int $irr,string $unit): int {
        if ($irr<1 || $irr>1000000000000) throw new InvalidArgumentException('amount_range');
        if ($unit==='IRR') return $irr;
        if ($unit==='IRT' && $irr%10===0) return intdiv($irr,10);
        throw new InvalidArgumentException('amount_unit');
    }
    private static function endpoint(string $provider,string $operation): string {
        return match($provider.':'.$operation){
            'zarinpal:send'=>self::ZP_BASE.'request.json','zarinpal:verify'=>self::ZP_BASE.'verify.json',
            'bitpay:send'=>self::BP_BASE.'gateway-send','bitpay:verify'=>self::BP_BASE.'gateway-result-second',
            default=>throw new InvalidArgumentException('unsupported_provider')};
    }
    private static function request(callable $transport,string $provider,string $op,array $fields): ?string {
        try {
            $type=$provider==='zarinpal'?'application/json':'application/x-www-form-urlencoded';
            $body=$provider==='zarinpal'?json_encode($fields,JSON_THROW_ON_ERROR):http_build_query($fields,'','&',PHP_QUERY_RFC3986);
            $r=$transport(self::endpoint($provider,$op),$type,$body);
            if(!is_array($r)||($r['status']??null)!==200||!is_string($r['body']??null)||strlen($r['body'])>65536)return null;
            return $r['body'];
        } catch(Throwable $e){return null;} // No payload, secret, callback or raw error logging
    }
    private static function json(?string $body): ?array {
        if($body===null)return null;
        try {$v=json_decode($body,true,16,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);return is_array($v)?$v:null;}
        catch(Throwable $e){return null;}
    }
    private static function outcome(string $status,string $reason): array {return ['status'=>$status,'reason'=>$reason];}
    private static function code(mixed $value,int $expected): bool {return $value===$expected||$value===(string)$expected;}
    private static function validate(string $provider,string $credential,int $irr,string $unit): int {
        if($provider==='zarinpal' && !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD',$credential))throw new InvalidArgumentException('merchant_format');
        if($provider==='bitpay'&&(!preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$credential)||$unit!=='IRR'))throw new InvalidArgumentException('api_or_unit');
        if(!in_array($provider,['zarinpal','bitpay'],true))throw new InvalidArgumentException('unsupported_provider');
        return self::amount($irr,$unit);
    }
    /** Callback URL is configured trusted site origin + random attempt public ID, never browser Host/redirect. */
    public static function start(string $provider,string $credential,int $irr,string $unit,int $factor,string $callback,string $description,callable $transport): array {
        $amount=self::validate($provider,$credential,$irr,$unit);
        $u=parse_url($callback);if($factor<1||!is_array($u)||($u['scheme']??'')!=='https'||empty($u['host'])||isset($u['user'])||isset($u['pass'])||isset($u['fragment'])||strlen($callback)>1000||strlen($description)>500||$description==='')throw new InvalidArgumentException('request_fields');
        if($provider==='zarinpal'){
            $r=self::json(self::request($transport,$provider,'send',['merchant_id'=>$credential,'amount'=>$amount,'currency'=>$unit,'callback_url'=>$callback,'description'=>$description]));
            $a=self::authority($r['data']['authority']??null);
            if(self::code($r['data']['code']??null,100)&&$a!==null&&empty($r['errors']))return ['status'=>'pending','token'=>$a,'redirect'=>'https://www.zarinpal.com/pg/StartPay/'.$a,'amount_irr'=>$irr,'provider_amount'=>$amount,'unit'=>$unit];
            return self::outcome('uncertain','request_not_confirmed');
        }
        $r=self::request($transport,$provider,'send',['api'=>$credential,'amount'=>$amount,'redirect'=>$callback,'factorId'=>$factor,'description'=>$description]);
        $a=self::digits($r===null?null:trim($r));
        if($a!==null)return ['status'=>'pending','token'=>$a,'redirect'=>self::BP_BASE.'gateway-'.$a.'-get','amount_irr'=>$irr,'provider_amount'=>$amount,'unit'=>$unit];
        return self::outcome('uncertain','request_not_confirmed');
    }
    /** Strict callback matching. GET vs POST conflict and duplicate raw keys must be rejected by HTTP boundary. */
    public static function callback(string $provider,string $token,array $input): array {
        if($provider==='zarinpal'){
            if(self::authority($token)===null||self::authority($input['Authority']??null)!==$token)return self::outcome('invalid','token_mismatch');
            if(($input['Status']??null)==='NOK')return self::outcome('cancelled_hint','not_authoritative');
            if(($input['Status']??null)!=='OK')return self::outcome('invalid','callback_status');
            return ['status'=>'verify','token'=>$token,'transaction'=>null];
        }
        if($provider==='bitpay'){
            if(self::digits($token)===null||self::digits($input['id_get']??null)!==$token)return self::outcome('invalid','token_mismatch');
            $trans=self::digits($input['trans_id']??null);
            if($trans===null)return self::outcome('invalid','transaction_missing');
            return ['status'=>'verify','token'=>$token,'transaction'=>$trans];
        }
        return self::outcome('invalid','unsupported_provider');
    }
    /** Verify only persisted token, factor, original immutable amount and merchant config generation.
     * An already-verified response 101 is not accepted as fresh evidence: recover previously persisted proof or reconcile. */
    public static function verify(string $provider,string $credential,int $irr,string $unit,int $factor,string $token,?string $trans,callable $transport): array {
        $amount=self::validate($provider,$credential,$irr,$unit);if($factor<1)throw new InvalidArgumentException('factor');
        if($provider==='zarinpal'){
            if(self::authority($token)===null)return self::outcome('invalid','token_invalid');
            $r=self::json(self::request($transport,$provider,'verify',['merchant_id'=>$credential,'authority'=>$token,'amount'=>$amount]));
            $code=$r['data']['code']??null;
            if(self::code($code,101))return self::outcome('reconcile','already_verified_without_persisted_proof');
            $ref=self::digits($r['data']['ref_id']??null);
            if(!self::code($code,100)||$ref===null||!empty($r['errors']))return self::outcome('uncertain','verify_not_confirmed');
            if(array_key_exists('amount',$r['data']) && self::digits($r['data']['amount'])!==(string)$amount)return self::outcome('reconcile','amount_mismatch');
        }else{
            if(self::digits($token)===null||self::digits($trans)===null)return self::outcome('invalid','transaction_invalid');
            $r=self::json(self::request($transport,$provider,'verify',['api'=>$credential,'id_get'=>$token,'trans_id'=>$trans,'json'=>1]));
            if(!self::code($r['status']??null,1))return self::outcome('uncertain','verify_not_confirmed');
            if(self::digits($r['amount']??null)!==(string)$amount||self::digits($r['factorId']??null)!==(string)$factor)return self::outcome('reconcile','amount_or_factor_mismatch');
            $ref=$trans;
        }
        // Digest of vetted fields only, not bank card, raw response, credentials, or personal data.
        $proof=hash('sha256',json_encode([$provider,$factor,$token,$ref,$irr,$unit,$amount],JSON_THROW_ON_ERROR));
        return ['status'=>'verified','provider'=>$provider,'reference'=>$ref,'amount_irr'=>$irr,'proof_digest'=>$proof];
    }
}
