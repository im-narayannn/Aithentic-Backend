<?php

namespace App\Library\Resources;

class Uuid
{

    /**
     * This used to generate unique string.
     *
     * @param $str
     * @return array|string|string[]
     */
    public static function unique($str)
    {
        $md5_bin_str = "";
        foreach (str_split($str, 2) as $byte_str) {
            $md5_bin_str .= chr(hexdec($byte_str));
        }
        $md5_b64_str = base64_encode($md5_bin_str);
        $md5_b64_str = substr($md5_b64_str, 0, 22);
        $url_safe_str = str_replace(array("+", "/"), array("-", "_"), $md5_b64_str);
        return $url_safe_str;
    }
}
