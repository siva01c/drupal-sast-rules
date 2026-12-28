<?php

// Fixtures for rules/drupal-php-hardening.yml.
// `ruleid:` marks the line below that the rule must report, `ok:` a line it must not.
//   semgrep --test rules/
// These are deliberately insecure examples (eval, disabled TLS verification, shell calls)
// used only as test input for the rules; they are never executed or loaded by Drupal.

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

function example_form_alter(array &$form, FormStateInterface $form_state, $form_id) {
  if ($form_id === 'example_contact_form') {
    // ruleid: drupal-form-token-disabled
    $form['#token'] = FALSE;
  }
}

// A statement outside any function.
// ruleid: drupal-form-token-disabled
$form['#token'] = FALSE;
