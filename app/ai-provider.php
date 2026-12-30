<?php
declare(strict_types=1);
function nwcm_e_registry():array{return [
 'avalai'=>['base'=>'https://api.avalai.ir/v1','models'=>['gpt-5.4-mini'=>['chat'=>'max_tokens','responses'=>'max_output_tokens'],'gpt-6.1-terra'=>['chat'=>'max_completion_tokens','responses'=>'max_output_tokens'],'deepseek-v4.1-flash'=>['chat'=>'max_tokens']]],
 'novin'=>['base'=>'https://iapi.novin.cloud/v1','models'=>['openai/gpt-4o-mini'=>['chat'=>'max_tokens'],'openai/gpt-4o'=>['chat'=>'max_tokens']]],
 // Explicit, documented text routes; fixed destinations, never a user URL or silent fallback.
 'openai'=>['base'=>'https://api.openai.com/v1','models'=>['gpt-6-luna'=>['responses'=>'max_output_tokens']]],
 'deepseek'=>['base'=>'https://api.deepseek.com','models'=>['deepseek-flash'=>['chat'=>'max_tokens']]],
 'groq'=>['base'=>'https://api.groq.com/openai/v1','models'=>['openai/gpt-oss-20b'=>['chat'=>'max_completion_tokens']]],
 ];}
function nwcm_e_profile_route(string $p,string $m,string $r):array{
 $g=nwcm_e_registry()[$p]??null;$cap=$g['models'][$m][$r]??null;if(!$cap)throw new DomainException('مدل یا مسیر پشتیبانی نشده است.');
 return ['url'=>$g['base'].($r==='responses'?'/responses':'/chat/completions'),'cap'=>$cap];
}
function nwcm_e_payload(array $p,string $system,string $input):array{
 $g=nwcm_e_profile_route($p['provider'],$p['model'],$p['route']);$b=['model'=>$p['model'],$g['cap']=>(int)$p['output_tokens'],'stream'=>false];
 if($p['provider']==='openai')$b['reasoning']=['effort'=>'none'];
 if($p['provider']==='deepseek')$b['thinking']=['type'=>'disabled'];
 if($p['provider']==='groq')$b['reasoning_effort']='low';
 return $p['route']==='responses'?$b+['instructions'=>$system,'input'=>$input,'store'=>false]:$b+['messages'=>[['role'=>'system','content'=>$system],['role'=>'user','content'=>$input]]];
}
function nwcm_e_http(array $p,string $key,array $body):array{
 $g=nwcm_e_profile_route($p['provider'],$p['model'],$p['route']);if(!extension_loaded('curl'))return ['status'=>0,'error'=>'curl_unavailable','body'=>'','rid'=>null];
 $curl=curl_init($g['url']);$buf='';$rid=null;
 curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>j($body),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','Authorization: Bearer '.$key],CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>45,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>function($h,$s)use(&$buf){if(strlen($buf)+strlen($s)>262144)return 0;$buf.=$s;return strlen($s);},CURLOPT_HEADERFUNCTION=>function($h,$s)use(&$rid){if(preg_match('/^(?:x-request-id|avalai-request-id):\s*([A-Za-z0-9._:-]{1,128})\s*$/i',$s,$m))$rid=$m[1];return strlen($s);}]);
 $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$err=$ok===false?(curl_errno($curl)===CURLE_OPERATION_TIMEDOUT?'timeout':'transport_error'):null;curl_close($curl);return ['status'=>$status,'error'=>$err,'body'=>$buf,'rid'=>$rid];
}
function nwcm_e_parse(array $p,array $r):array{
 $out=['text'=>null,'usage'=>null,'reason'=>$r['error']??'bad_response'];if(($r['error']??null)!==null)return $out;
 $status=$r['status']??0;if($status!==200){$out['reason']=match($status){400=>'bad_request',401,403=>'auth_error',402=>'payment_required',404=>'model_not_found',429=>'rate_limited',default=>'http_error'};return $out;}
 if(!is_string($r['body']??null)||strlen($r['body'])>262144)return $out;
 try{$d=json_decode($r['body'],true,30,JSON_THROW_ON_ERROR);}catch(JsonException){return $out;}
 if(!is_array($d))return $out;
 $u=$d['usage']??[];if(!is_array($u))$u=[];$a=$p['route']==='chat'?'prompt_tokens':'input_tokens';$b=$p['route']==='chat'?'completion_tokens':'output_tokens';
 if(is_int($u[$a]??null)&&is_int($u[$b]??null)&&$u[$a]>=0&&$u[$b]>=0&&$u[$a]<=10000000&&$u[$b]<=10000000&&($u['total_tokens']??null)===$u[$a]+$u[$b])$out['usage']=[$u[$a],$u[$b]];
 // A model mismatch never yields text; valid metering is still retained to prevent undercounting.
 if(($d['model']??null)!==$p['model']){$out['reason']='model_mismatch';return $out;}
 if($p['route']==='chat'){
 $c=$d['choices'][0]??[];$m=$c['message']??[];if(!is_array($d['choices']??null)||count($d['choices'])!==1||!is_array($c)||!is_array($m)||($c['finish_reason']??null)!=='stop'||($m['role']??null)!=='assistant'||isset($m['tool_calls'])||isset($m['function_call'])||!empty($m['refusal'])||!is_string($m['content']??null)){$out['reason']='incomplete_or_tool';return $out;}$t=$m['content'];
 }else{
 if(($d['status']??null)!=='completed'||!is_array($d['output']??null)){$out['reason']='incomplete_or_tool';return $out;}$t='';
 foreach($d['output'] as $m){if(!is_array($m)){$out['reason']='bad_response';return $out;}if(($m['type']??null)==='reasoning')continue;if(($m['type']??null)!=='message'||($m['role']??null)!=='assistant'||!is_array($m['content']??null)){$out['reason']='incomplete_or_tool';return $out;}
 foreach($m['content'] as $c){if(!is_array($c)||($c['type']??null)!=='output_text'||!is_string($c['text']??null)){$out['reason']='incomplete_or_tool';return $out;}$t.=$c['text'];}}
 }
 if(!preg_match('//u',$t)||trim($t)===''||strlen($t)>160000)return $out;
 $out['text']=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u','',$t);$out['reason']=$out['usage']?'ok':'usage_unknown';return $out;
}
