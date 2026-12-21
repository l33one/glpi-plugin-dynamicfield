<?php

require_once __DIR__ . '/bootstrap.php';
df_test_boot();

$GLOBALS['df_http_cookies'] = $GLOBALS['df_http_cookies'] ?? [];
if (!($GLOBALS['df_http_cleanup_registered'] ?? false)) {
   $GLOBALS['df_http_cleanup_registered'] = true;
   register_shutdown_function(static function () {
      foreach ($GLOBALS['df_http_cookies'] as $file) {
         if (is_file($file)) {
            unlink($file);
         }
      }
   });
}

function df_http_require_url(): string {
   $baseUrl = getenv('GLPI_TEST_URL');
   if (!$baseUrl) {
      df_skip('defina GLPI_TEST_URL para executar os testes HTTP');
   }
   if (!extension_loaded('curl')) {
      df_skip('extensão PHP curl não disponível');
   }
   return rtrim($baseUrl, '/');
}

function df_http_require_env(): string {
   $baseUrl = df_http_require_url();
   $user = getenv('GLPI_TEST_USER');
   $pass = getenv('GLPI_TEST_PASS');
   if (!$user || !$pass) {
      df_skip('defina GLPI_TEST_USER e GLPI_TEST_PASS para executar os testes HTTP');
   }
   return $baseUrl;
}

function df_http_cookie_file(): string {
   $file = tempnam(sys_get_temp_dir(), 'df_cookie_');
   $GLOBALS['df_http_cookies'][] = $file;
   return $file;
}

function df_http_request(string $url, string $cookieFile, string $method = 'GET', ?array $fields = null, array $headers = [], bool $follow = false): array {
   $ch = curl_init($url);
   $options = [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HEADER => true,
      CURLOPT_COOKIEJAR => $cookieFile,
      CURLOPT_COOKIEFILE => $cookieFile,
      CURLOPT_FOLLOWLOCATION => $follow,
      CURLOPT_TIMEOUT => 15,
      CURLOPT_HTTPHEADER => $headers,
   ];
   if ($method === 'POST') {
      $options[CURLOPT_POST] = true;
      $options[CURLOPT_POSTFIELDS] = http_build_query($fields ?? []);
   }
   curl_setopt_array($ch, $options);
   $response = curl_exec($ch);
   if ($response === false) {
      $error = curl_error($ch);
      curl_close($ch);
      df_assert_true(false, 'HTTP request failed: ' . $error);
   }
   $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
   $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
   curl_close($ch);

   return [
      'status' => $status,
      'headers' => substr($response, 0, $headerSize),
      'body' => substr($response, $headerSize),
   ];
}

function df_http_extract_login_csrf(string $html): string {
   if (preg_match('/<form[^>]*action="[^"]*\/front\/login\.php".*?<\/form>/s', $html, $form)) {
      if (preg_match('/name="_glpi_csrf_token" value="([^"]+)"/', $form[0], $match)) {
         return $match[1];
      }
   }
   if (preg_match('/name="_glpi_csrf_token" value="([^"]+)"/', $html, $match)) {
      return $match[1];
   }
   return '';
}

function df_http_extract_page_csrf(string $html): string {
   if (preg_match_all('/<meta\b[^>]*>/i', $html, $tags)) {
      foreach ($tags[0] as $tag) {
         if (stripos($tag, 'glpi:csrf_token') !== false && preg_match('/content="([^"]+)"/i', $tag, $match)) {
            return $match[1];
         }
      }
   }
   if (preg_match('/name="_glpi_csrf_token" value="([^"]+)"/', $html, $match)) {
      return $match[1];
   }
   return '';
}

function df_http_extract_login_form(string $html): string {
   if (preg_match('/<form[^>]*action="[^"]*\/front\/login\.php".*?<\/form>/s', $html, $form)) {
      return $form[0];
   }
   return $html;
}

function df_http_input_name_by_id(string $html, string $id): string {
   if (preg_match_all('/<input\b[^>]*>/i', $html, $tags)) {
      foreach ($tags[0] as $tag) {
         if (!preg_match('/\bid="' . preg_quote($id, '/') . '"/i', $tag)) {
            continue;
         }
         if (preg_match('/\bname="([^"]+)"/i', $tag, $match)) {
            return $match[1];
         }
      }
   }
   return '';
}

function df_http_login(string $baseUrl, string $user, string $pass): array {
   $cookie = df_http_cookie_file();
   $page = df_http_request($baseUrl . '/index.php', $cookie, 'GET', null, [], true);
   $loginToken = df_http_extract_login_csrf($page['body']);
   df_assert_true($loginToken !== '', 'login page exposes CSRF token');
   $loginForm = df_http_extract_login_form($page['body']);
   $loginNameField = df_http_input_name_by_id($loginForm, 'login_name') ?: 'login_name';
   $loginPasswordField = df_http_input_name_by_id($loginForm, 'login_password') ?: 'login_password';

   $login = df_http_request($baseUrl . '/front/login.php', $cookie, 'POST', [
      $loginNameField => $user,
      $loginPasswordField => $pass,
      'auth' => 'local',
      '_glpi_csrf_token' => $loginToken,
   ], [], true);
   df_assert_true($login['status'] < 400, 'HTTP login succeeded for ' . $user . ' (status ' . $login['status'] . ')');

   $csrf = df_http_extract_page_csrf($login['body']);
   if ($csrf === '') {
      $central = df_http_request($baseUrl . '/front/central.php', $cookie, 'GET', null, [], true);
      $csrf = df_http_extract_page_csrf($central['body']);
   }
   df_assert_true($csrf !== '', 'authenticated page exposes CSRF token');

   return ['cookie' => $cookie, 'csrf' => $csrf];
}

function df_http_json(array $response): array {
   $data = json_decode($response['body'], true);
   return is_array($data) ? $data : [];
}
