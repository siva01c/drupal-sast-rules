<?php

// Fixtures for rules/drupal-php-taint.yml.
// `ruleid:` marks the line below that the rule must report, `ok:` a line it must not.
//   semgrep --test rules/
// These are deliberately insecure examples (request input in SQL, file paths and redirects)
// used only as test input for the rules; they are never executed or loaded by Drupal.

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Symfony\Component\HttpFoundation\Request;

class TaintFixture {

  public function redirect(Request $request) {
    $target = $request->query->get('destination');
    // ruleid: drupal-open-redirect-from-request
    return new TrustedRedirectResponse($target);
  }

  public function redirectDirect() {
    // ruleid: drupal-open-redirect-from-request
    return new TrustedRedirectResponse($_GET['next']);
  }

  public function redirectFixed() {
    // ok: drupal-open-redirect-from-request
    return new TrustedRedirectResponse('https://example.com/done');
  }

  public function sql(Request $request) {
    $name = $request->query->get('name');
    // ruleid: drupal-sqli-from-request
    $rows = $this->database->query("SELECT * FROM {users} WHERE name = '" . $name . "'");
    $order = $_GET['order'];
    // ruleid: drupal-sqli-from-request
    $this->database->select('node', 'n')->where('n.title = ' . $order)->execute();
    // ok: drupal-sqli-from-request
    $ok = $this->database->query('SELECT * FROM {users} WHERE name = :name', [':name' => $name]);
    $id = (int) $request->query->get('id');
    // ok: drupal-sqli-from-request
    $this->database->query('SELECT * FROM {users} WHERE uid = ' . $id);
  }

  public function ssrf(Request $request) {
    $url = $request->query->get('url');
    // ruleid: drupal-ssrf-from-request
    $a = $this->httpClient->request('GET', $url);
    // ruleid: drupal-ssrf-from-request
    $b = \Drupal::httpClient()->get($_POST['feed']);
    // ruleid: drupal-ssrf-from-request, drupal-path-traversal-from-request
    $c = file_get_contents($url);
    // ok: drupal-ssrf-from-request
    $d = $this->httpClient->request('GET', 'https://api.example.com/v1/items?q=' . rawurlencode($request->query->get('q')));
  }

  public function page(Request $request) {
    $term = $request->query->get('q');
    // ruleid: drupal-xss-markup-from-request
    $a = ['#markup' => $term];
    // ruleid: drupal-xss-markup-from-request
    $b = ['#markup' => '<h2>' . $_GET['title'] . '</h2>'];
    // ok: drupal-xss-markup-from-request
    $c = ['#markup' => Html::escape($term)];
    // ok: drupal-xss-markup-from-request
    $d = ['#markup' => Xss::filter($term)];
    // ok: drupal-xss-markup-from-request
    $e = ['#plain_text' => $term];
    // ok: drupal-xss-markup-from-request
    $f = ['#markup' => $this->t('Results for @term', ['@term' => $term])];
    // ruleid: drupal-xss-markup-from-request, drupal-translation-string-from-request
    $g = ['#markup' => $this->t($term)];
    // ruleid: drupal-xss-markup-from-request, drupal-translation-string-from-request
    $h = ['#markup' => $this->t('<b>' . $term . '</b>')];
    // ruleid: drupal-translation-string-from-request
    $i = t($_GET['label']);
    // ok: drupal-translation-string-from-request
    $j = $this->t('Page @number', ['@number' => (int) $request->query->get('page')]);
    $options = ['in_stock' => 'In stock', 'sold_out' => 'Sold out'];
    $key = $request->query->get('availability');
    // ok: drupal-translation-string-from-request
    $k = isset($options[$key]) ? $this->t($options[$key]) : $key;
  }

  public function files(Request $request) {
    $file = $request->query->get('file');
    // ruleid: drupal-path-traversal-from-request
    $a = file_get_contents('/var/data/' . $file);
    // ruleid: drupal-path-traversal-from-request
    readfile($_GET['path']);
    // ruleid: drupal-path-traversal-from-request
    unlink($request->request->get('name'));
    // ok: drupal-path-traversal-from-request
    $b = file_get_contents('/var/data/' . basename($file));
    // ok: drupal-path-traversal-from-request
    $c = file_get_contents('/var/data/fixed.txt');
  }


  public function moreSources(Request $request) {
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $request->get('a') . "'");
    $all = $request->query->all();
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $all['a'] . "'");
    $agent = $_SERVER['HTTP_USER_AGENT'];
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $agent . "'");
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . \Drupal::request()->get('a') . "'");
    // ruleid: drupal-sqli-from-request
    $this->database->queryRange("SELECT 1 FROM {t} WHERE a = '" . $request->query->get('a') . "'", 0, 1);
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $this->config->get('a') . "'");
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $this->cache->get('a') . "'");
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $_SERVER['REQUEST_TIME'] . "'");
    // ok: drupal-path-traversal-from-request
    $a = file_get_contents($_SERVER['DOCUMENT_ROOT'] . '/robots.txt');
    // ruleid: drupal-path-traversal-from-request
    return new BinaryFileResponse('/var/data/' . $request->query->get('file'));
  }

  public function moreMarkup(Request $request) {
    $term = $request->query->get('q');
    // ok: drupal-xss-markup-from-request
    $a = ['#markup' => t('Results for @term', ['@term' => $term])];
    // ok: drupal-xss-markup-from-request
    $b = ['#markup' => new TranslatableMarkup('Results for @term', ['@term' => $term])];
    // ok: drupal-xss-markup-from-request
    $c = ['#markup' => $this->formatPlural(2, 'One result for @term', '@count results for @term', ['@term' => $term])];
    // ok: drupal-xss-markup-from-request
    $d = ['#markup' => \Drupal\Component\Utility\Html::escape($term)];
    // ok: drupal-xss-markup-from-request
    $e = ['#markup' => \Drupal\Component\Utility\Xss::filter($term)];
    // ruleid: drupal-xss-markup-from-request, drupal-translation-string-from-request
    $f = ['#markup' => t('<b>' . $term . '</b>')];
    // ruleid: drupal-xss-markup-from-request, drupal-translation-string-from-request
    $f2 = ['#markup' => $this->t("Results for $term")];
    // ruleid: drupal-xss-markup-from-request, drupal-translation-string-from-request
    $f3 = ['#markup' => $this->formatPlural(2, "One result for $term", "@count results for $term")];
    // ruleid: drupal-xss-markup-from-request, drupal-translation-string-from-request
    $f4 = ['#markup' => new TranslatableMarkup("Results for ${term}")];
    // ruleid: drupal-xss-markup-from-request
    $g = ['#prefix' => '<div class="' . $term . '">', '#suffix' => '</div>'];
    // ruleid: drupal-xss-markup-from-request
    $h = ['#children' => $term];
    // ok: drupal-xss-markup-from-request
    $i = ['#prefix' => '<div class="' . Html::escape($term) . '">'];
  }

}

// Form API input: values from $form_state are sources like request parameters.
class TaintFormFixture {

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $name = $form_state->getValue('name');
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT * FROM {users} WHERE name = '" . $name . "'");
    $values = $form_state->getValues();
    // ruleid: drupal-ssrf-from-request
    $this->httpClient->request('GET', $values['feed_url']);
    $input = $form_state->getUserInput();
    // ruleid: drupal-path-traversal-from-request
    readfile('/var/data/' . $input['file']);
    // ruleid: drupal-open-redirect-from-request
    $form_state->setResponse(new TrustedRedirectResponse($form_state->getValue('next')));
    // ruleid: drupal-translation-string-from-request
    $this->messenger()->addStatus($this->t($form_state->getValue('message')));
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $form_state->getValue(['group', 'a']) . "'");
    // ok: drupal-sqli-from-request
    $this->database->query('SELECT * FROM {users} WHERE name = :name', [':name' => $name]);
    // ok: drupal-sqli-from-request
    $this->database->query('SELECT * FROM {users} WHERE uid = ' . (int) $form_state->getValue('uid'));
    $labels = ['a' => 'Alpha', 'b' => 'Beta'];
    $choice = $form_state->getValue('choice');
    // ok: drupal-translation-string-from-request
    $this->messenger()->addStatus($this->t($labels[$choice]));
    // ok: drupal-path-traversal-from-request
    readfile('/var/data/' . basename($input['file']));
  }

  public function previewCallback(array &$form, FormStateInterface $formState) {
    // ruleid: drupal-xss-markup-from-request
    return ['#markup' => '<p>' . $formState->getValue('preview') . '</p>'];
  }

  public function rebuild() {
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $this->formState->getValue('a') . "'");
  }

  // A form state reached through its own methods, or a subform state, is still form input.
  public function chained(array &$form, FormStateInterface $form_state, $subform_state) {
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $form_state->cleanValues()->getValues()['a'] . "'");
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $form_state->getCompleteFormState()->getValue('a') . "'");
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $subform_state->getValue('a') . "'");
  }

  // Names that only contain the letters "formState" are not form states.
  public function lookalikes($platformState, $transform_state, $form_state) {
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $platformState->getValue('a') . "'");
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $transform_state->getValue('a') . "'");
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $form_state->getFormObject()->getEntity()->get('a')->getValue() . "'");
  }

  // An entity loaded by an id from the input carries database values, not the input.
  public function loadedEntity(array &$form, FormStateInterface $form_state, Request $request) {
    $fid = $form_state->getValue(['icon_file', '0']);
    if ($file = $this->entityTypeManager->getStorage('file')->load($fid)) {
      // ok: drupal-path-traversal-from-request
      $icon = file_get_contents($file->getFileUri());
    }
    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($form_state->getValue('nids'));
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . reset($nodes)->id() . "'");
    $media = Media::load($request->query->get('mid'));
    // ok: drupal-ssrf-from-request
    $this->httpClient->get($media->field_url->value);
    // The id itself is still input.
    // ruleid: drupal-path-traversal-from-request
    readfile('/var/data/' . $fid);
    // Another loader can return the input itself: not a sanitizer.
    // ruleid: drupal-path-traversal-from-request
    readfile($this->templateLoader->load($fid));
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . Parser::load($request->query->get('q')) . "'");
    $term = \Drupal\taxonomy\Entity\Term::load($request->query->get('tid'));
    // ok: drupal-open-redirect-from-request
    return new TrustedRedirectResponse($term->field_link->uri);
  }

  // getValue() of a field item, typed data or a config object is not form input.
  public function notAFormState($entity, $item) {
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $entity->get('title')->getValue() . "'");
    // ok: drupal-xss-markup-from-request
    $a = ['#markup' => $item->getValue()['value']];
    // ok: drupal-xss-markup-from-request
    $b = ['#markup' => $this->state->getValues()];
  }

}
