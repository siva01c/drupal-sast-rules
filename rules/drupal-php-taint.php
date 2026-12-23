<?php

// Fixtures for rules/drupal-php-taint.yml.
// `ruleid:` marks the line below that the rule must report, `ok:` a line it must not.
//   semgrep --test rules/
// These are deliberately insecure examples (request input in SQL, file paths and redirects)
// used only as test input for the rules; they are never executed or loaded by Drupal.

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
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
