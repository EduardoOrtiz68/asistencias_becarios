<?php
declare(strict_types=1);

/** Resuelve los permisos de rol más las excepciones personales. Denegar prevalece. */
function aclResolve(array $catalog,array $role,array $overrides,bool $root):array {
    $allowed=[];
    $base=array_fill_keys($role,true);
    foreach($catalog as $p){
        $code=$p['codigo'];
        if($root){$allowed[$code]=true;continue;}
        if((int)$p['reservado']===1)continue;
        $value=array_key_exists($code,$overrides)?(int)$overrides[$code]===1:isset($base[$code]);
        if($value)$allowed[$code]=true;
    }
    return $allowed;
}

