<?php

// Fixtures for rules/drupal-php-hardening.yml.
// `ruleid:` marks the line below that the rule must report, `ok:` a line it must not.
//   semgrep --test rules/
// These are deliberately insecure examples (eval, disabled TLS verification, shell calls)
// used only as test input for the rules; they are never executed or loaded by Drupal.

use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class HardeningFixture {

  public function accessCheck() {
    // ruleid: drupal-entity-query-access-check-disabled
    $a = $this->storage->getQuery()->accessCheck(FALSE)->execute();
    // ruleid: drupal-entity-query-access-check-disabled
    $b = $this->storage->getQuery()->accessCheck(false)->execute();
    // ok: drupal-entity-query-access-check-disabled
    $c = $this->storage->getQuery()->accessCheck(TRUE)->execute();
  }

  public function unserializing($data) {
    // ruleid: drupal-unserialize-without-allowed-classes
    $a = unserialize($data);
    // ruleid: drupal-unserialize-without-allowed-classes
    $b = unserialize($data, ['allowed_classes' => TRUE]);
    // ok: drupal-unserialize-without-allowed-classes
    $c = unserialize($data, ['allowed_classes' => FALSE]);
    // ok: drupal-unserialize-without-allowed-classes
    $d = unserialize($data, ['allowed_classes' => [MyValue::class]]);
    // ok: drupal-unserialize-without-allowed-classes
    $e = unserialize($data, ['allowed_classes' => false, 'max_depth' => 4]);
  }

  public function respond() {
    try {
      $this->service->run();
    }
    catch (\Exception $e) {
      // ruleid: drupal-exception-message-in-response
      return new JsonResponse(['error' => $e->getMessage()], 500);
    }
    try {
      $this->service->run();
    }
    catch (\Throwable $e) {
      // ruleid: drupal-exception-message-in-response
      return new CacheableJsonResponse(['status' => 'failed', 'detail' => ['message' => $e->getMessage()]], 500);
    }
    try {
      $this->service->run();
    }
    catch (\Exception $e) {
      // ruleid: drupal-exception-message-in-response
      return new Response($e->getMessage(), 500);
    }
    try {
      $this->service->run();
    }
    catch (\Exception $e) {
      $this->logger->error('Run failed: @message', ['@message' => $e->getMessage()]);
      // ok: drupal-exception-message-in-response
      return new JsonResponse(['error' => 'The request failed.'], 500);
    }
    // ok: drupal-exception-message-in-response
    return new JsonResponse(['error' => 'Not found.'], 404);
  }

  public function translate($name, $kind) {
    // ruleid: drupal-translation-string-built-at-runtime
    $a = $this->t('Hello ' . $name);
    // ruleid: drupal-translation-string-built-at-runtime
    $b = t('Deleted ' . $kind . ' items');
    // ruleid: drupal-translation-string-built-at-runtime
    $c = new TranslatableMarkup('Item ' . $name);
    // ruleid: drupal-translation-string-built-at-runtime
    $d = $this->t("Hello $name");
    // ok: drupal-translation-string-built-at-runtime
    $e = $this->t('Hello @name', ['@name' => $name]);
    // ok: drupal-translation-string-built-at-runtime
    $f = t('Static text');
    // ok: drupal-translation-string-built-at-runtime
    $g = $this->t('Cost: $5 per item');
  }

  public function http() {
    // ruleid: drupal-tls-verification-disabled
    $a = $this->client->request('GET', 'https://example.com/', ['verify' => FALSE]);
    // ruleid: drupal-tls-verification-disabled
    $options['verify'] = false;
    // ruleid: drupal-tls-verification-disabled
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    // ruleid: drupal-tls-verification-disabled
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    // ok: drupal-tls-verification-disabled
    $b = $this->client->request('GET', 'https://example.com/', ['verify' => TRUE]);
    // ok: drupal-tls-verification-disabled
    $c = $this->client->request('GET', 'https://example.com/', ['verify' => '/etc/ssl/certs/ca.pem']);
    // ok: drupal-tls-verification-disabled
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
  }

  public function shell($file, $dir) {
    // ruleid: drupal-shell-command-with-variable
    exec('convert ' . $file . ' out.png');
    // ruleid: drupal-shell-command-with-variable
    $out = shell_exec("ls $dir");
    // ruleid: drupal-shell-command-with-variable
    system($command);
    // ruleid: drupal-shell-command-with-variable
    $p = Process::fromShellCommandline($cmd);
    // ok: drupal-shell-command-with-variable
    exec('git rev-parse HEAD');
    // ok: drupal-shell-command-with-variable
    $q = new Process(['convert', $file, 'out.png']);
  }

  public function evaluating($code) {
    // ruleid: drupal-eval
    eval($code);
    // ok: drupal-eval
    $result = $this->evaluator->run($code);
  }

  public function render($template, $label) {
    // ruleid: drupal-inline-template-from-variable
    $a = ['#type' => 'inline_template', '#template' => $template, '#context' => []];
    // ruleid: drupal-inline-template-from-variable
    $b = ['#template' => '<p>' . $label . '</p>', '#type' => 'inline_template'];
    // ok: drupal-inline-template-from-variable
    $c = ['#type' => 'inline_template', '#template' => '<p>{{ label }}</p>', '#context' => ['label' => $label]];
    // ok: drupal-inline-template-from-variable
    $d = ['#type' => 'markup', '#markup' => 'x'];
  }

  public function fetch($url, $config) {
    // ruleid: drupal-http-client-url-not-constant
    $a = $this->httpClient->request('GET', $url);
    // ruleid: drupal-http-client-url-not-constant
    $b = $this->client->get($url, ['timeout' => 5]);
    // ruleid: drupal-http-client-url-not-constant
    $c = \Drupal::httpClient()->get($url);
    // ok: drupal-http-client-url-not-constant
    $d = $this->httpClient->request('GET', 'https://api.example.com/v1/items');
    // ok: drupal-http-client-url-not-constant
    $e = $this->cache->get($key);
  }


  public function respondMore() {
    try {
      $this->service->run();
    }
    catch (\Exception $e) {
      // ruleid: drupal-exception-message-in-response
      return new JsonResponse(['error' => $e->getMessage()], 500);
    }
    finally {
      $this->service->close();
    }
    try {
      $this->service->run();
    }
    catch (\InvalidArgumentException $e) {
      // ok: drupal-exception-message-in-response
      $this->messenger()->addError($this->t('The value is not valid.'));
    }
    catch (\Exception $e) {
      // ruleid: drupal-exception-message-in-response
      $this->messenger()->addError($e->getMessage());
    }
  }

  public function shellEscaped($file, $dir) {
    // ok: drupal-shell-command-with-variable
    exec('convert ' . escapeshellarg($file) . ' out.png');
    // ok: drupal-shell-command-with-variable
    $out = shell_exec('ls ' . escapeshellarg($dir) . ' ' . escapeshellarg($file));
    // ruleid: drupal-shell-command-with-variable
    exec('convert ' . escapeshellarg($file) . ' ' . $dir);
    // ruleid: drupal-shell-command-with-variable
    exec(escapeshellcmd('convert ' . $file));
    // ruleid: drupal-shell-command-with-variable
    exec("convert ${file} out.png");
  }

  // A form that saves: the token must stay.
  public function buildSettingsForm(array $form, FormStateInterface $form_state): array {
    $form['name'] = ['#type' => 'textfield', '#title' => $this->t('Name')];
    // ruleid: drupal-form-token-disabled
    $form['#token'] = FALSE;
    return $form;
  }

  public function submitSettingsForm(array &$form, FormStateInterface $form_state): void {
    $this->configFactory->getEditable('example.settings')->set('name', $form_state->getValue('name'))->save();
  }

  public function buildDeleteForm(array $form, FormStateInterface $form_state): array {
    return [
      '#title' => $this->t('Delete item'),
      // ruleid: drupal-form-token-disabled
      '#token' => false,
      'actions' => ['submit' => ['#type' => 'submit', '#value' => $this->t('Delete')]],
    ];
  }

  public function buildPostForm(array $form, FormStateInterface $form_state): array {
    $form['#method'] = 'post';
    foreach ($this->items as $item) {
      if ($item->isLocked()) {
        // ruleid: drupal-form-token-disabled
        $form['#token'] = FALSE;
      }
    }
    return $form;
  }

  // GET forms (search, filter): core sets #token to FALSE on them itself.
  public function buildSearchForm(array $form, FormStateInterface $form_state): array {
    $form = [
      '#method' => 'get',
      // ok: drupal-form-token-disabled
      '#token' => FALSE,
      'keys' => ['#type' => 'search'],
    ];
    return $form;
  }

  public function buildFilterForm(array $form, FormStateInterface $form_state): array {
    // ok: drupal-form-token-disabled
    $form['#token'] = FALSE;
    $form['#method'] = 'GET';
    return $form;
  }

  public function buildSortForm(array $form, FormStateInterface $form_state): array {
    $form_state->setMethod('GET');
    // ok: drupal-form-token-disabled
    $form['#token'] = FALSE;
    return $form;
  }

  // Neither a commented-out line nor another object's setMethod() makes it a GET form.
  public function buildCommentedForm(array $form, FormStateInterface $form_state): array {
    // $form['#method'] = 'get';
    // ruleid: drupal-form-token-disabled
    $form['#token'] = FALSE;
    return $form;
  }

  public function buildRequestForm(array $form, FormStateInterface $form_state): array {
    $request->setMethod('GET');
    // ruleid: drupal-form-token-disabled
    $form['#token'] = FALSE;
    return $form;
  }

  public function buildTokenForm(array $form, FormStateInterface $form_state): array {
    // ok: drupal-form-token-disabled
    $form['#token'] = 'example_custom_token';
    // ok: drupal-form-token-disabled
    $form['#token'] = TRUE;
    // ok: drupal-form-token-disabled
    $other = ['#token' => 'example_custom_token', '#type' => 'container'];
    // ok: drupal-form-token-disabled
    $more = ['#token' => TRUE];
    return $form;
  }

}

class UploadValidatorsFixture {

  public function validators($extensions) {
    $a = [
      // ruleid: drupal-upload-validators-allow-all-extensions
      'FileExtension' => [],
      'FileSizeLimit' => ['fileLimit' => 1048576],
    ];
    // ruleid: drupal-upload-validators-allow-all-extensions
    $b = ["FileExtension" => array()];
    // ruleid: drupal-upload-validators-allow-all-extensions
    $validators['FileExtension'] = [];
    $element = [
      '#type' => 'managed_file',
      '#upload_validators' => [
        // ruleid: drupal-upload-validators-allow-all-extensions
        'file_validate_extensions' => '',
      ],
    ];
    // ruleid: drupal-upload-validators-allow-all-extensions
    $c = file_save_upload('file', ['file_validate_extensions' => []]);
    // ruleid: drupal-upload-validators-allow-all-extensions
    $validators['file_validate_extensions'] = '';

    // ok: drupal-upload-validators-allow-all-extensions
    $d = ['FileExtension' => ['extensions' => 'jpg jpeg png']];
    // ok: drupal-upload-validators-allow-all-extensions
    $e = ['FileExtension' => ['extensions' => $extensions]];
    // A missing extension validator is safe: the upload handler adds its default list.
    // ok: drupal-upload-validators-allow-all-extensions
    $f = ['FileSizeLimit' => ['fileLimit' => 1048576], 'FileIsImage' => []];
    // An empty list keeps the validator, which then rejects every file (fail closed).
    // ok: drupal-upload-validators-allow-all-extensions
    $g = ['FileExtension' => ['extensions' => '']];
    // ok: drupal-upload-validators-allow-all-extensions
    $h = ['file_validate_extensions' => ['']];
    // ok: drupal-upload-validators-allow-all-extensions
    $i = ['file_validate_extensions' => ['pdf txt']];
    // ok: drupal-upload-validators-allow-all-extensions
    $validators['FileExtension'] = ['extensions' => 'csv'];
    // ok: drupal-upload-validators-allow-all-extensions
    $j = ['#upload_validators' => []];
    // The list is set in the next statement.
    // ok: drupal-upload-validators-allow-all-extensions
    $more['FileExtension'] = [];
    $more['FileExtension']['extensions'] = 'jpg png';
  }

  public function conditionalList($extensions) {
    // The list is only set on one path: every extension is allowed when it is empty.
    // ruleid: drupal-upload-validators-allow-all-extensions
    $v['FileExtension'] = [];
    if ($extensions) {
      $v['FileExtension']['extensions'] = $extensions;
    }
    return $v;
  }

  public function entriesInBetween($extensions) {
    // Reported: the list is not set by the next statement.
    // ruleid: drupal-upload-validators-allow-all-extensions
    $w['FileExtension'] = [];
    // ruleid: drupal-upload-validators-allow-all-extensions
    $other = ['FileExtension' => []];
    // ruleid: drupal-upload-validators-allow-all-extensions
    $legacy = ['file_validate_extensions' => ''];
    $w['FileExtension']['extensions'] = $extensions;
  }

}

class AlwaysAllowedAccessCheck implements AccessInterface {

  public function access(AccountInterface $account) {
    // ruleid: drupal-access-check-always-allowed
    return AccessResult::allowed();
  }

}

final class OpenAccess extends AccessCheckBase implements ContainerInjectionInterface, AccessInterface {

  public function access(Route $route, AccountInterface $account): AccessResultInterface {
    // ruleid: drupal-access-check-always-allowed
    return \Drupal\Core\Access\AccessResult::allowed()->addCacheContexts(['user.roles'])->setCacheMaxAge(0);
  }

}

class ExampleAccessCheck {

  public static function access() {
    // ruleid: drupal-access-check-always-allowed
    return AccessResult::allowed()->cachePerPermissions();
  }

}

class ConditionalAccessCheck implements AccessInterface {

  public function access(AccountInterface $account, NodeInterface $node) {
    // ok: drupal-access-check-always-allowed
    return AccessResult::allowedIf($node->isPublished())->addCacheableDependency($node);
  }

  public function accessBranch(AccountInterface $account) {
    if ($account->isAuthenticated()) {
      // ok: drupal-access-check-always-allowed
      return AccessResult::allowed();
    }
    return AccessResult::forbidden();
  }

}

class GuardedAccessCheck implements AccessInterface {

  public function access(AccountInterface $account) {
    if (!$this->config->get('enabled')) {
      return AccessResult::forbidden();
    }
    // ok: drupal-access-check-always-allowed
    return AccessResult::allowed();
  }

}

class CombinedAccessCheck implements AccessInterface {

  public function access(AccountInterface $account) {
    // ok: drupal-access-check-always-allowed
    return AccessResult::allowed()->andIf(AccessResult::allowedIfHasPermission($account, 'use example'));
  }

}

class NotAnAccessChecker {

  public function access() {
    // ok: drupal-access-check-always-allowed
    return AccessResult::allowed();
  }

}

class WeakRandomFixture {

  public function secrets($user, array $items) {
    // ruleid: drupal-weak-random-for-secret
    $token = md5(uniqid(mt_rand(), TRUE));
    // ruleid: drupal-weak-random-for-secret
    $this->resetToken = sha1(rand());
    // ruleid: drupal-weak-random-for-secret
    $data['api_key'] = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 32);
    // ruleid: drupal-weak-random-for-secret
    $password .= $chars[mt_rand(0, strlen($chars) - 1)];
    $record = [
      'uid' => $user->id(),
      // ruleid: drupal-weak-random-for-secret
      'verification_code' => mt_rand(100000, 999999),
    ];
    // ruleid: drupal-weak-random-for-secret
    $this->state->set('example.cron_secret', uniqid());
    // ruleid: drupal-weak-random-for-secret
    $newPass = $chars[array_rand($chars)];
    // ruleid: drupal-weak-random-for-secret
    $SALT = lcg_value();
    // ruleid: drupal-weak-random-for-secret
    $apiKey = uniqid('key_');
    // ruleid: drupal-weak-random-for-secret
    $nonce = base_convert((string) mt_rand(), 10, 36);

    // ruleid: drupal-weak-random-for-secret
    $tokens[] = md5(uniqid());
    // ruleid: drupal-weak-random-for-secret
    $passwords[$user->id()] = uniqid();
    // ruleid: drupal-weak-random-for-secret
    $otp[0] = mt_rand();
    // ruleid: drupal-weak-random-for-secret
    $this->tokens[$user->id()][] = uniqid();
    // ruleid: drupal-weak-random-for-secret
    $user->setPassword(uniqid());
    // ruleid: drupal-weak-random-for-secret
    $entity->setValue('token', uniqid());
    // ruleid: drupal-weak-random-for-secret
    $passcode = mt_rand(100000, 999999);
    // ruleid: drupal-weak-random-for-secret
    $passphrase = uniqid();
    // ruleid: drupal-weak-random-for-secret
    $csrftoken = md5(uniqid());
    // ruleid: drupal-weak-random-for-secret
    $authtoken = uniqid();
    // The last subscript is a quoted key: it decides, not the array name.
    // ok: drupal-weak-random-for-secret
    $tokens['label'] = uniqid();
    // The secret word is in the subscript, not in the array name.
    // ok: drupal-weak-random-for-secret
    $items[$token] = uniqid();
    // ok: drupal-weak-random-for-secret
    $user->setUsername(uniqid());

    // A CSPRNG is fine.
    // ok: drupal-weak-random-for-secret
    $token = Crypt::randomBytesBase64(32);
    // ok: drupal-weak-random-for-secret
    $otp = random_int(100000, 999999);
    // ok: drupal-weak-random-for-secret
    $salt = bin2hex(random_bytes(16));
    // Not a secret: display order, sampling, loop variables.
    // ok: drupal-weak-random-for-secret
    $delta = mt_rand(0, count($items) - 1);
    // ok: drupal-weak-random-for-secret
    $key = array_rand($items);
    // ok: drupal-weak-random-for-secret
    $cache_key = 'example:' . mt_rand();
    // ok: drupal-weak-random-for-secret
    $tokenizer = uniqid();
    // ok: drupal-weak-random-for-secret
    $variables['cache_hash'] = substr(hash('sha256', uniqid()), 0, 6);
    // ok: drupal-weak-random-for-secret
    $passed = rand(0, 1);
    // ok: drupal-weak-random-for-secret
    $status_code = mt_rand(200, 204);
    // ok: drupal-weak-random-for-secret
    $build['#attributes']['id'] = 'block-' . uniqid();
    // ok: drupal-weak-random-for-secret
    $token = $this->csrfToken->get('example');
  }

  public function generateToken() {
    // ruleid: drupal-weak-random-for-secret
    return md5(uniqid((string) rand(), TRUE));
  }

  public function pickColor(array $colors) {
    // ok: drupal-weak-random-for-secret
    return $colors[array_rand($colors)];
  }

}
function example_form_alter(array &$form, FormStateInterface $form_state, $form_id) {
  if ($form_id === 'example_contact_form') {
    // ruleid: drupal-form-token-disabled
    $form['#token'] = FALSE;
  }
}

// A statement outside any function.
// ruleid: drupal-form-token-disabled
$form['#token'] = FALSE;

// A number or a letters-and-digits value right after '//', '://' or '@' is the host.
class RedirectNumericHostFixture {

  public function go($request) {
    // ruleid: drupal-open-redirect-numeric-host
    $a = new TrustedRedirectResponse('//' . (int) $request->query->get('ip'));
    // ruleid: drupal-open-redirect-numeric-host
    $b = new TrustedRedirectResponse('https://' . $request->query->getInt('ip') . '/x');
    // ruleid: drupal-open-redirect-numeric-host
    $c = new TrustedRedirectResponse('https://user@' . intval($request->query->get('ip')));
    // ruleid: drupal-open-redirect-numeric-host
    $d = new TrustedRedirectResponse('//' . $request->query->getAlnum('host'));
    $ip = (int) $request->query->get('ip');
    // ruleid: drupal-open-redirect-numeric-host
    $e = new TrustedRedirectResponse('http://' . $ip);
    // ok: drupal-open-redirect-numeric-host
    $f = new TrustedRedirectResponse('/node/' . (int) $request->query->get('id'));
    // ok: drupal-open-redirect-numeric-host
    $g = new TrustedRedirectResponse('//example.com/node/' . (int) $request->query->get('id'));
    // ok: drupal-open-redirect-numeric-host
    return new TrustedRedirectResponse('https://example.com/?page=' . $request->query->getInt('page'));
  }

  // The host built in a variable first, and with sprintf().
  public function viaVariable($request) {
    // ruleid: drupal-open-redirect-numeric-host
    $url = '//' . $request->query->getInt('ip');
    // ruleid: drupal-open-redirect-numeric-host
    $target = sprintf('https://%d/x', (int) $request->query->get('ip'));
    $a = new TrustedRedirectResponse($target);
    return new TrustedRedirectResponse($url);
  }

  // Built in a closure, returned fully qualified after an early return.
  public function closureAndEarlyReturn($request, $fallback) {
    $build = function () use ($request) {
      // ruleid: drupal-open-redirect-numeric-host
      return 'https://' . $request->query->getDigits('ip');
    };
    if ($fallback) {
      return new \Drupal\Core\Routing\TrustedRedirectResponse($build());
    }
    // ruleid: drupal-open-redirect-numeric-host
    return new \Drupal\Core\Routing\TrustedRedirectResponse('//' . (int) $request->query->get('ip'));
  }
  // `@` is the end of the userinfo only after `//`; alone it is a DateTime timestamp.
  public function atSign($request, $timestamp, $host) {
    // ruleid: drupal-open-redirect-numeric-host
    $a = 'https://user@' . (int) $request->query->get('ip');
    // ruleid: drupal-open-redirect-numeric-host
    $b = '//u@' . (int) $request->query->get('ip');
    // ok: drupal-open-redirect-numeric-host
    $c = new \DateTime('@' . (int) $timestamp);
    // ok: drupal-open-redirect-numeric-host
    $d = new \DateTimeImmutable('@' . (int) $request->query->get('since'));
    // ok: drupal-open-redirect-numeric-host
    $e = date_create('@' . intval($timestamp));
    // ok: drupal-open-redirect-numeric-host
    $f = 'mailto:info@' . (int) $timestamp;
    // ok: drupal-open-redirect-numeric-host
    $g = 'https://example.com/?u=a@' . (int) $timestamp;
  }

  // sprintf(): only the first conversion of the format, when it is the host, gets $NUM.
  public function sprintfPositions($request, $host) {
    // ruleid: drupal-open-redirect-numeric-host
    $a = sprintf('//%s/x', $request->query->getAlnum('host'));
    // ruleid: drupal-open-redirect-numeric-host
    $b = sprintf('https://user@%d', (int) $request->query->get('ip'));
    // ruleid: drupal-open-redirect-numeric-host
    $c = sprintf('https://%1$d/%1$d', (int) $request->query->get('ip'));
    // ok: drupal-open-redirect-numeric-host
    $d = sprintf('%d items, see https://%s/', (int) $request->query->get('n'), $host);
    // ok: drupal-open-redirect-numeric-host
    $e = sprintf('https://%2$s/node/%1$d', (int) $request->query->get('id'), $host);
    // A literal %% consumes no argument.
    // ruleid: drupal-open-redirect-numeric-host
    $f = sprintf('100%% of https://%s', (int) $request->query->get('n'));
    // ok: drupal-open-redirect-numeric-host
    $i = sprintf('https://%%20.example.com/%d', (int) $request->query->get('n'));
    // ok: drupal-open-redirect-numeric-host
    $g = sprintf('@%d', (int) $request->query->get('ts'));
    // ok: drupal-open-redirect-numeric-host
    $h = sprintf('https://example.com/node/%d', (int) $request->query->get('id'));
    // The number followed by `@` is the user name; the host is fixed.
    // ok: drupal-open-redirect-numeric-host
    $j = sprintf('ftp://%d@files.example.com/', (int) $request->query->get('uid'));
    // ok: drupal-open-redirect-numeric-host
    $k = sprintf('ftp://%1$d:secret@files.example.com/', (int) $request->query->get('uid'));
    // ok: drupal-open-redirect-numeric-host
    $l = 'ftp://' . (int) $request->query->get('uid') . '@files.example.com/';
    // An `@` after the path does not end a user name.
    // ruleid: drupal-open-redirect-numeric-host
    $m = sprintf('https://%d/mail@example.com', (int) $request->query->get('ip'));
    // ruleid: drupal-open-redirect-numeric-host
    $n = 'https://' . (int) $request->query->get('ip') . '/mail@example.com';
    // ruleid: drupal-open-redirect-numeric-host
    $o = 'https://user@' . (int) $request->query->get('ip') . '/?to=a@b';
    // An `@` after a space, a quote or markup is not the end of a user name.
    // ruleid: drupal-open-redirect-numeric-host
    $p = 'See https://' . (int) $request->query->get('ip') . ' or mail admin@example.com';
    // ruleid: drupal-open-redirect-numeric-host
    $q = sprintf('<a href="https://%d">admin@example.com</a>', (int) $request->query->get('ip'));
    // A placeholder or a value after `@` is the host: still reported (through the user name).
    // ruleid: drupal-open-redirect-numeric-host
    $r = sprintf('https://%d@%d/', (int) $request->query->get('uid'), (int) $request->query->get('ip'));
    // ruleid: drupal-open-redirect-numeric-host
    $s = 'https://' . $request->query->getAlnum('u') . '@' . $request->query->getAlnum('h');
    // A `%s`, a filter() value or a variable before the `@` can hold `evil.com/`, which ends
    // the host there: still reported.
    // ruleid: drupal-open-redirect-numeric-host
    $t = sprintf('ftp://%d:%s@files.example.com/', (int) $request->query->get('uid'), $pass);
    // ruleid: drupal-open-redirect-numeric-host
    $u = sprintf('https://%s@cdn.example.com/', $request->query->filter('u'));
    // ruleid: drupal-open-redirect-numeric-host
    $v = sprintf('https://%d%s@cdn.example.com/', (int) $request->query->get('ip'), $path);
    // ruleid: drupal-open-redirect-numeric-host
    $w = 'https://' . $request->query->filter('u') . '@files.example.com/';
    $uid = (int) $request->query->get('uid');
    // ruleid: drupal-open-redirect-numeric-host
    $x = 'ftp://' . $uid . '@files.example.com/';
    // ruleid: drupal-open-redirect-numeric-host
    $y = 'https://' . (int) $request->query->get('uid') . '@' . (int) $request->query->get('ip');
    // A numeric user name with the host in the next literal or with a quote in the password.
    // ok: drupal-open-redirect-numeric-host
    $z = sprintf('ftp://%d@', (int) $request->query->get('uid')) . 'files.example.com';
    // The host after a format that ends in `@` is a value: still reported.
    // ruleid: drupal-open-redirect-numeric-host
    $ad = sprintf('https://%d@', (int) $request->query->get('uid')) . (int) $request->query->get('ip');
    // ruleid: drupal-open-redirect-numeric-host
    $ae = sprintf('https://%s@', $request->query->filter('u')) . 'files.example.com';
    // ok: drupal-open-redirect-numeric-host
    $aa = sprintf("ftp://%d:it's@files.example.com/", (int) $request->query->get('uid'));
    // ok: drupal-open-redirect-numeric-host
    $ab = 'ftp://' . $request->query->getInt('uid') . '@files.example.com/';
    // Any text between `//` and the `@` before the value counts as a user part: a lenient
    // parser puts the number in the host. An e-mail address after a URL in a sentence is
    // reported too (a false positive kept on the safe side).
    // ruleid: drupal-open-redirect-numeric-host
    $ac = 'See https://example.com or mail user@' . (int) $request->query->get('n');
    // ruleid: drupal-open-redirect-numeric-host
    $af = 'ftp://john@example.com@' . (int) $request->query->get('ip');
    // ruleid: drupal-open-redirect-numeric-host
    $ag = 'http://user name@' . (int) $request->query->get('ip');
    // ruleid: drupal-open-redirect-numeric-host
    $ah = sprintf('ftp://john@example.com@%d/', (int) $request->query->get('ip'));
    // The same user part before a numeric user name: the host is the fixed one after it.
    // ok: drupal-open-redirect-numeric-host
    $ai = 'ftp://john@example.com@' . (int) $request->query->get('uid') . '@files.example.com';
    // ok: drupal-open-redirect-numeric-host
    $aj = 'ftp://john@example.com@' . intval($request->query->get('uid')) . '@files.example.com';
    // ok: drupal-open-redirect-numeric-host
    $ak = 'ftp://john@example.com@' . $request->query->getInt('uid') . '@files.example.com';
    // ok: drupal-open-redirect-numeric-host
    $al = 'ftp://john@example.com@' . $request->query->getDigits('uid') . '@files.example.com';
    // ok: drupal-open-redirect-numeric-host
    $am = 'ftp://john@example.com@' . $request->query->getAlnum('uid') . '@files.example.com';
    // ok: drupal-open-redirect-numeric-host
    $an = 'ftp://john@example.com@' . $request->query->getAlpha('uid') . '@files.example.com';
    // ok: drupal-open-redirect-numeric-host
    $ao = sprintf('ftp://john@example.com@%d@', (int) $request->query->get('uid')) . 'files.example.com';
  }

}


class DangerousUploadExtensionsFixture {

  public function validators(FieldStorageDefinitionInterface $field, $extensions) {
    $a = [
      // ruleid: drupal-upload-extensions-dangerous
      'FileExtension' => ['extensions' => 'jpg png svg'],
    ];
    // ruleid: drupal-upload-extensions-dangerous
    $b = ['FileExtension' => ['extensions' => "pdf HTML txt"]];
    // ruleid: drupal-upload-extensions-dangerous
    $validators['FileExtension'] = ['extensions' => 'php5 txt'];
    // ruleid: drupal-upload-extensions-dangerous
    $validators['FileExtension']['extensions'] = 'zip phar';
    $element = [
      '#type' => 'managed_file',
      '#upload_validators' => [
        // ruleid: drupal-upload-extensions-dangerous
        'file_validate_extensions' => ['htm xhtml'],
      ],
    ];
    // ruleid: drupal-upload-extensions-dangerous
    $legacy['file_validate_extensions'] = ['gif shtml'];
    // ruleid: drupal-upload-extensions-dangerous
    $settings = ['file_extensions' => 'txt js', 'max_filesize' => '2 MB'];
    // ruleid: drupal-upload-extensions-dangerous
    $field->setSetting('file_extensions', 'svgz png');

    // ok: drupal-upload-extensions-dangerous
    $c = ['FileExtension' => ['extensions' => 'jpg jpeg png gif webp']];
    // ok: drupal-upload-extensions-dangerous
    $d = ['FileExtension' => ['extensions' => 'pdf doc docx odt txt csv']];
    // A list in a variable is not checked.
    // ok: drupal-upload-extensions-dangerous
    $e = ['FileExtension' => ['extensions' => $extensions]];
    // Words that contain an extension are not one.
    // ok: drupal-upload-extensions-dangerous
    $f = ['FileExtension' => ['extensions' => 'json svgx phpt jsonld']];
    // ok: drupal-upload-extensions-dangerous
    $field->setSetting('file_directory', 'svg');
    // ok: drupal-upload-extensions-dangerous
    $g = ['#description' => 'No svg or html, please.'];
  }

}

class DangerousAllowedTagsFixture {

  public function filter($text) {
    // ruleid: drupal-xss-filter-dangerous-allowed-tags
    $a = Xss::filter($text, ['p', 'a', 'script']);
    // ruleid: drupal-xss-filter-dangerous-allowed-tags
    $b = \Drupal\Component\Utility\Xss::filter($text, array_merge(Xss::getAdminTagList(), ['iframe']));
    // ruleid: drupal-xss-filter-dangerous-allowed-tags
    $c = Xss::filter($text, ["em", "STYLE"]);
    $build = [
      '#markup' => $text,
      // ruleid: drupal-xss-filter-dangerous-allowed-tags
      '#allowed_tags' => ['form', 'input', 'button'],
    ];
    // ruleid: drupal-xss-filter-dangerous-allowed-tags
    $build['#allowed_tags'] = ['base', 'a'];

    // ok: drupal-xss-filter-dangerous-allowed-tags
    $d = Xss::filter($text, ['p', 'a', 'em', 'strong', 'video', 'source']);
    // ok: drupal-xss-filter-dangerous-allowed-tags
    $e = Xss::filter($text);
    // ok: drupal-xss-filter-dangerous-allowed-tags
    $f = Xss::filterAdmin($text);
    // ok: drupal-xss-filter-dangerous-allowed-tags
    $g = ['#markup' => $text, '#allowed_tags' => ['p', 'br', 'scripture']];
    // The tag name in the text, not in the list.
    // ok: drupal-xss-filter-dangerous-allowed-tags
    $h = Xss::filter('script', ['p']);
    // Tags removed from the list.
    // ok: drupal-xss-filter-dangerous-allowed-tags
    $i = Xss::filter($text, array_diff(Xss::getAdminTagList(), ['form', 'style']));
  }

}

class AccessResultCacheFixture {

  public function access(AccountInterface $account, NodeInterface $node) {
    // ruleid: drupal-access-result-missing-user-cache-context
    $a = AccessResult::allowedIf($account->hasPermission('edit example'));
    // ruleid: drupal-access-result-missing-user-cache-context
    $b = AccessResult::allowedIf($node->getOwnerId() == $account->id())->addCacheableDependency($node);
    // A permission context does not vary by user.
    // ruleid: drupal-access-result-missing-user-cache-context
    $c = AccessResult::allowedIf($node->getOwnerId() === $this->currentUser->id())->cachePerPermissions();
    // ruleid: drupal-access-result-missing-user-cache-context
    $d = \Drupal\Core\Access\AccessResult::forbiddenIf(\Drupal::currentUser()->isAnonymous(), 'Log in first.');
    // ruleid: drupal-access-result-missing-user-cache-context
    $e = AccessResult::allowedIf(in_array('editor', $account->getRoles(), TRUE) && $node->isPublished());
    // ruleid: drupal-access-result-missing-user-cache-context
    $f = AccessResult::allowedIf($account->hasPermission("administer example"));

    // ok: drupal-access-result-missing-user-cache-context
    $g = AccessResult::allowedIfHasPermission($account, 'edit example');
    // ok: drupal-access-result-missing-user-cache-context
    $h = AccessResult::allowedIf($account->hasPermission('edit example'))->cachePerPermissions();
    // ok: drupal-access-result-missing-user-cache-context
    $i = AccessResult::allowedIf($node->getOwnerId() == $account->id())->cachePerUser()->addCacheableDependency($node);
    // ok: drupal-access-result-missing-user-cache-context
    $j = AccessResult::allowedIf($account->isAuthenticated())->addCacheContexts(['user.roles:authenticated']);
    // ok: drupal-access-result-missing-user-cache-context
    $k = AccessResult::allowedIf($account->id() == 1)->addCacheContexts(['user']);
    // ok: drupal-access-result-missing-user-cache-context
    $l = AccessResult::allowedIf($node->isPublished())->addCacheableDependency($node);
    // ok: drupal-access-result-missing-user-cache-context
    $m = AccessResult::allowedIf($account->id() == $node->getOwnerId())->setCacheMaxAge(0);
    // ok: drupal-access-result-missing-user-cache-context
    $n = AccessResult::allowedIf($account->id() == $node->getOwnerId())->addCacheableDependency($account);
    // The target user entity, not the current user.
    // ok: drupal-access-result-missing-user-cache-context
    $o = AccessResult::allowedIf($user->id() != 1);
  }

  public function viaVariable(AccountInterface $account, NodeInterface $node) {
    // ok: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($node->getOwnerId() == $account->id());
    $result->addCacheableDependency($node);
    return $result->cachePerUser();
  }

  public function viaVariablePermissions(AccountInterface $account) {
    // ok: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($account->hasPermission('view example'));
    $result->cachePerPermissions();
    return $result;
  }

  public function returnedContext(AccountInterface $account) {
    // ok: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($account->id() == 1);
    return $result->addCacheContexts(['user']);
  }

  public function returnedMaxAge(AccountInterface $account) {
    // ok: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($account->id() == 1);
    return $result->setCacheMaxAge(0);
  }

  public function returnedChain(AccountInterface $account, NodeInterface $node) {
    // ok: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($account->id() == 1);
    return $result->cachePerUser()->addCacheableDependency($node);
  }

  public function accountDependency(AccountInterface $account) {
    // ok: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($account->id() == 1);
    $result->addCacheableDependency($account);
    return $result;
  }

  public function mergedMaxAge(AccountInterface $account) {
    // ok: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($account->id() == 1);
    $result->mergeCacheMaxAge(0);
    return $result;
  }

  public function otherAccountSpellings(NodeInterface $node) {
    // ok: drupal-access-result-missing-user-cache-context
    $a = AccessResult::allowedIf($node->getOwnerId() == $this->current_user->id())->addCacheableDependency($this->current_user);
    // ok: drupal-access-result-missing-user-cache-context
    $b = AccessResult::allowedIf($node->getOwnerId() == $this->currentUser()->id())->addCacheableDependency($this->currentUser());
  }

  public function returnedWrongContext(AccountInterface $account) {
    // ruleid: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($account->id() == 1);
    return $result->addCacheContexts(['url']);
  }

  public function unrelatedVariable(AccountInterface $account, NodeInterface $node) {
    $meta = new CacheableMetadata();
    // ruleid: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($node->getOwnerId() == $account->id());
    $meta->addCacheContexts(['user']);
    $meta->cachePerUser();
    return $result;
  }

  public function viaVariableWrongContext(AccountInterface $account, NodeInterface $node) {
    // ruleid: drupal-access-result-missing-user-cache-context
    $result = AccessResult::allowedIf($node->getOwnerId() == $account->id());
    $result->cachePerPermissions();
    return $result;
  }

}
