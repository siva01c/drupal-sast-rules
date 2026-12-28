<?php

// Fixtures for rules/drupal-php-taint.yml.
// `ruleid:` marks the line below that the rule must report, `ok:` a line it must not.
//   semgrep --test rules/
// These are deliberately insecure examples (request input in SQL, file paths and redirects)
// used only as test input for the rules; they are never executed or loaded by Drupal.
// No upper-case TRUE / FALSE and no `match` in this file: with them, Semgrep misses the
// "${term}" line below (see README, "Things that cost time here"). Fixtures with them:
// drupal-php-taint.php8.php.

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

  // The operator of condition() reaches the SQL as it is: core refuses only UNION and
  // [-'"();], so "= 1 OR pass LIKE" compiles to `"status" = 1 OR PASS LIKE :placeholder`.
  public function conditionOperator(Request $request) {
    $op = $request->query->get('op');
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->fields('u', ['uid'])->condition('status', 1, $op)->execute();
    // ruleid: drupal-sqli-from-request
    $this->database->delete('watchdog')->condition('wid', 10, $request->request->get('op'))->execute();
    // An entity query passes an operator it does not know to the database condition.
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getQuery()->condition('title', 'x', $_GET['op'], 'en')->execute();
    // ruleid: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->fields('n', ['uid'])->groupBy('n.uid')->havingCondition('cnt', 1, $op)->execute();
    // ruleid: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->groupBy('n.uid')->having('COUNT(n.nid) > ' . $request->query->get('min'))->execute();
    // ok: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->groupBy('n.uid')->having('COUNT(n.nid) > :min', [':min' => $request->query->get('min')])->execute();
    // An aggregate entity query writes the function and the operator into a having() snippet.
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->conditionAggregate('nid', 'COUNT', 1, $op)->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->conditionAggregate('nid', $request->query->get('fn'), 1, '>')->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->conditionAggregate('nid', $request->query->get('fn'), 1)->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->aggregate('nid', $request->query->get('fn'))->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->sortAggregate('nid', $request->query->get('fn'), 'DESC')->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->existsAggregate('nid', $request->query->get('fn'))->execute();
    // ok: drupal-sqli-from-request, drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->conditionAggregate('nid', 'COUNT', $request->query->get('min'), '>')->execute();
    // ok: drupal-sqli-from-request, drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->sortAggregate('nid', 'COUNT', $request->query->get('dir'))->execute();
    // The value is a placeholder, the operator a constant.
    // ok: drupal-sqli-from-request, drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->condition('name', $request->query->get('name'), 'LIKE')->execute();
    // ok: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', (int) $request->query->get('status'), '=')->execute();
  }

  // An allow-list check is a guard, not a transformation: still reported, on purpose (a false
  // positive to dismiss). A guard sanitizer would also clear the cases below it. `todook:`
  // would assert nothing on either engine, so these are `ruleid:`.
  public function conditionOperatorAllowList(Request $request) {
    $op = $request->query->get('op');
    if (!in_array($op, ['=', '<>', '<', '>'], true)) {
      throw new \InvalidArgumentException('Invalid operator.');
    }
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    $other = $request->query->get('other');
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, in_array($other, ['=', '<>'], true) ? $other : '=')->execute();
  }

  // Checks that do not limit the value: a deny-list, an ignored result, the failing branch
  // and a list taken from the request.
  public function conditionOperatorNotAGuard(Request $request, array $blocked) {
    $op = $request->query->get('op');
    if (in_array($op, ['UNION', 'OR'], true)) {
      return [];
    }
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    in_array($op, ['=', '<>'], true);
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    if (!in_array($op, ['=', '<>'], true)) {
      // ruleid: drupal-sqli-from-request
      $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
      return [];
    }
    $sort = $request->query->get('sort');
    if (in_array($sort, $request->query->all('allowed'), true)) {
      // ruleid: drupal-query-identifier-from-request
      $this->database->select('users_field_data', 'u')->orderBy($sort)->execute();
    }
    if (!in_array($sort, $blocked, true)) {
      // ruleid: drupal-query-identifier-from-request
      $this->database->select('users_field_data', 'u')->orderBy($sort)->execute();
    }
  }

  // A loose in_array() is no check either.
  public function conditionOperatorLoose(Request $request) {
    $op = $request->query->get('op');
    if (!in_array($op, ['=', '<>'])) {
      return [];
    }
    // ruleid: drupal-sqli-from-request
    return $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
  }

  // An operator mapped to constants carries no input.
  public function conditionOperatorMapped(Request $request) {
    $op = $request->query->get('op');
    switch ($op) {
      case 'gt':
        $by_switch = '>';
        break;

      default:
        $by_switch = '=';
    }
    // ok: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->condition('created', 0, $by_switch)->execute();
    $operators = ['gt' => '>', 'lt' => '<'];
    // ok: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->condition('created', 0, $operators[$op] ?? '=')->execute();
  }

  // The field and the sort field are escaped by core: no SQL injection, but the caller
  // chooses the column (an oracle on a column the page does not show).
  public function queryIdentifier(Request $request) {
    $field = $request->query->get('field');
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->fields('u', ['uid'])->condition($field, 'x')->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->fields('u', ['uid'])->orderBy($request->query->get('order'))->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('user')->getQuery()->sort($_GET['sort'], 'DESC')->execute();
    // escapeField() keeps the column name, which is the risk here.
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->orderBy($this->database->escapeField($field))->execute();
    // ruleid: drupal-sqli-from-request, drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->condition($field, 1, $request->query->get('op'))->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->groupBy('u.status')->havingCondition($field, 1, '>')->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->conditionAggregate($field, 'COUNT', 1, '>')->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('user')->getAggregateQuery()->groupBy('status')->aggregate($field, 'MAX')->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->sortAggregate($field, 'MAX')->execute();
    // Core maps every sort direction other than DESC to ASC.
    // ok: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->orderBy('name', $request->query->get('dir'))->execute();
    // ok: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getQuery()->sort('created', $request->query->get('dir'))->execute();
    // A condition group carries the input as its values, not as a field name.
    $or = $this->database->condition('OR')->condition('name', '%' . $request->query->get('q') . '%', 'LIKE')->condition('mail', $request->query->get('q'));
    // ok: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->condition($or)->execute();
  }

  // A field checked against a fixed list is still reported (dismiss it); one mapped to a fixed
  // list is not.
  public function queryIdentifierAllowList(Request $request) {
    $field = $request->query->get('field');
    if (!in_array($field, ['name', 'created'], true)) {
      $field = 'name';
    }
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->orderBy($field, 'ASC')->execute();
    $sorts = ['newest' => 'created', 'name' => 'name'];
    // ok: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('user')->getQuery()->sort($sorts[$request->query->get('sort')] ?? 'name')->execute();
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

  // A submitted operator or sort field is input like a request parameter.
  public function filterSubmit(array &$form, FormStateInterface $form_state) {
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('created', $form_state->getValue('since'), $form_state->getValue('operator'))->execute();
    $sort = $form_state->getValue(['filters', 'sort']);
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->orderBy($sort, $form_state->getValue('direction'))->execute();
    // ok: drupal-sqli-from-request, drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->condition('name', $form_state->getValue('name'), '=')->execute();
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
