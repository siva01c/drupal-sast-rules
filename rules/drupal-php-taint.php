<?php

// Fixtures for rules/drupal-php-taint.yml.
// `ruleid:` marks the line below that the rule must report, `ok:` a line it must not.
//   semgrep --test rules/
// These are deliberately insecure examples (request input in SQL, file paths and redirects)
// used only as test input for the rules; they are never executed or loaded by Drupal.
// No upper-case TRUE / FALSE and no `match` in this file: with them, Semgrep misses the
// "${term}" line below (see README, "Things that cost time here"). Fixtures with them:
// drupal-php-taint.php8.php.

use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Database\Query\Condition;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Htmx\Htmx;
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
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->notExistsAggregate('nid', $request->query->get('fn'))->execute();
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

// Query parts that take raw SQL besides query() and where(): join conditions, the join type and
// the value expression of an update or merge query.
class TaintRawSqlFixture {

  public function joins(Request $request) {
    $id = $request->query->get('id');
    // ruleid: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->leftJoin('users_field_data', 'u', 'u.uid = n.uid AND u.name = ' . $id);
    $query = $this->database->select('node_field_data', 'n');
    // ruleid: drupal-sqli-from-request
    $query->join('users_field_data', 'u', "u.uid = n.uid AND u.status = $id");
    // ruleid: drupal-sqli-from-request
    $query->innerJoin('taxonomy_index', 't', 't.nid = n.nid AND t.tid = ' . $request->request->get('tid'));
    // ruleid: drupal-sqli-from-request
    $query->addJoin('LEFT OUTER', 'users_field_data', 'u', 'u.uid = ' . $id);
    // ruleid: drupal-sqli-from-request
    $query->addJoin($request->query->get('type'), 'users_field_data', 'u', 'u.uid = n.uid');
    // The type is raw SQL whatever the condition is, a condition object included.
    // ruleid: drupal-sqli-from-request
    $query->addJoin($request->query->get('type'), 'users_field_data', 'u', $this->database->condition('AND')->where('u.uid = n.uid'));
    // ruleid: drupal-sqli-from-request
    $query->addJoin($id, 'users_field_data', 'u', new Condition('AND'));
    // The value as a placeholder argument.
    // ok: drupal-sqli-from-request
    $query->leftJoin('users_field_data', 'u', 'u.uid = n.uid AND u.name = :name', [':name' => $id]);
    // ok: drupal-sqli-from-request
    $query->leftJoin('users_field_data', 'u', 'u.uid = n.uid AND u.uid = ' . (int) $id);
    // A condition object compiles its values as placeholders.
    // ok: drupal-sqli-from-request
    $query->leftJoin('users_field_data', 'u', $this->database->condition('AND')->where('u.uid = n.uid')->condition('u.name', $id));
    $on = $this->database->condition('AND')->where('u.uid = n.uid')->condition('u.name', $id);
    // ok: drupal-sqli-from-request
    $query->leftJoin('users_field_data', 'u', $on);
    $on2 = (new Condition('AND'))->condition('u.status', $id);
    // ok: drupal-sqli-from-request
    $query->addJoin('INNER', 'users_field_data', 'u', $on2);
    // ok: drupal-sqli-from-request
    $query->leftJoin('users_field_data', 'u', $query->orConditionGroup()->condition('u.name', $id));
    $on3 = $query->andConditionGroup()->condition('u.name', $id);
    // ok: drupal-sqli-from-request
    $query->addJoin('INNER', 'users_field_data', 'u', $on3);
  }

  public function expressions(Request $request) {
    $step = $request->query->get('step');
    // ruleid: drupal-sqli-from-request
    $this->database->update('counter')->expression('total', 'total + ' . $step)->execute();
    // ruleid: drupal-sqli-from-request
    $this->database->merge('counter')->key('name', 'hits')->fields(['total' => 1])->expression('total', "total + $step")->execute();
    // ok: drupal-sqli-from-request
    $this->database->update('counter')->expression('total', 'total + :step', [':step' => $step])->execute();
    // ok: drupal-sqli-from-request
    $this->database->update('counter')->fields(['total' => $step])->execute();
  }

}

// Selected columns and the other field arguments of a query: escaped by core, but the caller
// chooses the column.
class TaintQueryColumnFixture {

  public function columns(Request $request) {
    $column = $request->query->get('column');
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->fields('u', ['uid', $column])->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->fields('u', $request->query->all('columns'))->execute();
    $query = $this->database->select('users_field_data', 'u');
    // ruleid: drupal-query-identifier-from-request
    $query->addField('u', $column, 'value');
    // ruleid: drupal-query-identifier-from-request
    $query->isNull($column);
    // ruleid: drupal-query-identifier-from-request
    $query->isNotNull($request->query->get('column'));
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('user')->getQuery()->accessCheck(true)->exists($column)->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('user')->getQuery()->accessCheck(true)->notExists($column, 'en')->execute();
    $entity_query = $this->entityTypeManager->getStorage('user')->getQuery();
    // ruleid: drupal-query-identifier-from-request
    $entity_query->exists($column);
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->existsAggregate($column, 'COUNT')->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->groupBy('uid')->notExistsAggregate($column, 'COUNT')->execute();
    // Insert, update and merge queries take values in fields(), not a table alias.
    // ok: drupal-query-identifier-from-request
    $this->database->insert('log')->fields(['message' => $column])->execute();
    // ok: drupal-query-identifier-from-request
    $this->database->insert('log')->fields(['type', 'message'], ['search', $column])->execute();
    // ok: drupal-query-identifier-from-request
    $this->database->update('log')->fields(['message' => $column])->execute();
    // A database subquery built with an input value, and exists() of other objects.
    $subquery = $this->database->select('node_field_data', 'n')->fields('n', ['uid'])->condition('n.title', $column);
    // ok: drupal-query-identifier-from-request
    $query->exists($subquery);
    // ok: drupal-query-identifier-from-request
    $query->notExists($this->database->select('node_field_data', 'n')->fields('n', ['uid'])->condition('n.title', $column));
    // ok: drupal-query-identifier-from-request
    $this->filesystem->exists($column);
    // ok: drupal-query-identifier-from-request
    $this->configStorage->exists($request->query->get('name'));
  }

}

// Request accessors of Symfony 6.3+ (and the only ones on Symfony 8 / Drupal 12): the InputBag
// getters, getPayload(), toArray() and the raw route parameters.
class TaintSymfonyRequestFixture {

  public function bags(Request $request) {
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $request->query->getString('a') . "'");
    // ruleid: drupal-xss-markup-from-request
    $a = ['#markup' => $request->request->getString('title')];
    // ruleid: drupal-path-traversal-from-request
    readfile('/var/data/' . $request->cookies->getString('file'));
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $request->query->filter('a') . "'");
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $request->query->filter('a', '', FILTER_DEFAULT) . "'");
    // A validated e-mail address or URL is still a string chosen by the client.
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $request->request->filter('mail', null, FILTER_VALIDATE_EMAIL) . "'");
    // ok: drupal-sqli-from-request
    $this->database->query('SELECT 1 FROM {t} WHERE a = ' . $request->query->filter('a', 0, FILTER_VALIDATE_INT));
    // ok: drupal-sqli-from-request
    $this->database->query('SELECT 1 FROM {t} WHERE a = ' . $request->query->filter('a', 0, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE));
    // ok: drupal-sqli-from-request
    $this->database->query('SELECT 1 FROM {t} WHERE a = ' . $request->query->getInt('a'));
    // ok: drupal-sqli-from-request
    $this->database->query('SELECT 1 FROM {t} WHERE a = ' . $request->query->getDigits('a'));
    // ok: drupal-xss-markup-from-request
    $b = ['#markup' => $request->query->getBoolean('a') ? 'yes' : 'no'];
    // ok: drupal-path-traversal-from-request
    readfile('/var/data/' . $request->query->getAlnum('file') . '.txt');
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $request->query->getAlpha('a') . "'");
    // Letters are enough to name a column.
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->orderBy($request->query->getAlpha('sort'))->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->fields('u', [$request->query->getAlnum('column')])->execute();
    // ok: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->orderBy('name', $request->query->getAlpha('dir'))->execute();
    // ... and a host (`localhost`, an internal service name).
    // ruleid: drupal-ssrf-from-request
    $this->httpClient->request('GET', 'http://' . $request->query->getAlnum('service') . '/status');
    // ok: drupal-ssrf-from-request
    $this->httpClient->request('GET', 'https://api.example.com/items/' . $request->query->getDigits('id'));
  }

  public function payload(Request $request) {
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $request->getPayload()->get('a') . "'");
    $payload = $request->getPayload();
    // ruleid: drupal-ssrf-from-request
    $this->httpClient->request('GET', $payload->getString('url'));
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $payload->all()['a'] . "'");
    // ok: drupal-sqli-from-request
    $this->database->query('SELECT 1 FROM {t} WHERE a = ' . $payload->getInt('a'));
    // ok: drupal-xss-markup-from-request
    $a = ['#markup' => $request->getPayload()->getAlnum('a')];
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->orderBy($payload->getAlpha('sort'))->execute();
    $json = $request->toArray();
    // ruleid: drupal-open-redirect-from-request
    return new TrustedRedirectResponse($json['destination']);
  }

  // getPayload() and toArray() of other objects are not request input.
  public function lookalikes($event, $entity, $message) {
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $event->getPayload()->get('a') . "'");
    // ok: drupal-xss-markup-from-request
    $a = ['#markup' => $entity->toArray()['title']];
    // ok: drupal-ssrf-from-request
    $this->httpClient->request('GET', $message->getPayload()['url']);
  }

  // The raw route parameters are strings from the path; the other route attributes are not.
  public function routeAttributes(Request $request) {
    // ruleid: drupal-path-traversal-from-request
    readfile('/var/data/' . $request->attributes->get('_raw_variables')->get('file'));
    $raw = $request->attributes->get('_raw_variables');
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $raw->get('slug') . "'");
    // ok: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $request->attributes->get('_route') . "'");
    // ok: drupal-xss-markup-from-request
    $a = ['#markup' => $request->attributes->get('node')->label()];
  }

}

// HTMX: the request headers that HtmxRequestInfoTrait reads are input, and the Htmx attributes
// that htmx runs as JavaScript are sinks.
class TaintHtmxForm extends FormBase {

  public function buildForm(array $form, FormStateInterface $form_state) {
    $target = $this->getHtmxTarget();
    // ruleid: drupal-xss-markup-from-request
    $form['a'] = ['#markup' => '<div id="' . $target . '">'];
    // ruleid: drupal-sqli-from-request
    $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $this->getHtmxTriggerName() . "'");
    // ruleid: drupal-open-redirect-from-request
    $form_state->setResponse(new TrustedRedirectResponse($this->getHtmxCurrentUrl()));
    // ruleid: drupal-path-traversal-from-request
    readfile('/var/data/' . $this->getHtmxSource());
    // ruleid: drupal-translation-string-from-request
    $form['b'] = ['#plain_text' => $this->t($this->getHtmxRequestType())];
    // Drupal 11: the text a user typed into an hx-prompt dialog, and the trigger's id.
    // ruleid: drupal-xss-markup-from-request
    $form['d'] = ['#markup' => $this->getHtmxPrompt() . ' (' . $this->getHtmxTrigger() . ')'];
    // ok: drupal-xss-markup-from-request
    $form['c'] = ['#markup' => $this->isHtmxRequest() ? 'partial' : 'full'];
    return $form;
  }

  public function htmxSinks(array &$form, Request $request, FormStateInterface $form_state) {
    $code = $request->query->get('code');
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->on('click', $code)->applyTo($form['a']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->post($this->url)->on('::after-request', 'refresh(' . $form_state->getValue('id') . ')')->applyTo($form['b']);
    // The array form: event names and actions are both script.
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->on(['click' => $code])->applyTo($form['c']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->on([$this->getHtmxTarget() => 'refresh()'])->applyTo($form['d']);
    // The event is part of the attribute name: `click onmouseover=alert(1) x` adds an attribute.
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->on($request->query->get('event'), 'refresh()')->applyTo($form['e']);
    // ruleid: drupal-htmx-js-from-request
    $this->htmx->trigger('click[' . $code . ']');
    // ruleid: drupal-htmx-js-from-request
    (new \Drupal\Core\Htmx\Htmx())->confirm($code)->applyTo($form['f']);
    // ruleid: drupal-htmx-js-from-request
    Htmx::createFromRenderArray($form['g'])->status($code, 'swap:innerHTML')->applyTo($form['g']);
    $hx = new Htmx();
    // ruleid: drupal-htmx-js-from-request
    $hx->on('click', $code);
    // ruleid: drupal-htmx-js-from-request
    $hx->get($this->url)->target('#result')->on('click', $code);
    $from_array = Htmx::createFromRenderArray($form['o']);
    // ruleid: drupal-htmx-js-from-request
    $from_array->on('click', $code)->applyTo($form['o']);
    // Assigned from a chain, and a longer chain on the variable.
    $builder = (new Htmx())->post($this->url);
    // ruleid: drupal-htmx-js-from-request
    $builder->on('click', $code);
    // ruleid: drupal-htmx-js-from-request
    $builder->get($this->url)->target('#result')->swap('outerHTML')->on('click', $code);
    // HTML escaping, t() placeholders included, does not make a script safe.
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->on('click', 'show(' . Html::escape($code) . ')')->applyTo($form['h']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->on('click', $this->t('show(@code)', ['@code' => $code]))->applyTo($form['i']);
    // Letters are enough to call another global function.
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->on('click', $request->query->getAlpha('callback') . '()')->applyTo($form['n']);
    // A JSON-encoded literal, a number and a fixed script are safe.
    // ok: drupal-htmx-js-from-request
    (new Htmx())->on('click', 'show(' . Json::encode($code) . ')')->applyTo($form['j']);
    // ok: drupal-htmx-js-from-request
    (new Htmx())->on('click', 'select(' . (int) $code . ')')->applyTo($form['k']);
    // ok: drupal-htmx-js-from-request
    (new Htmx())->on('click', 'refresh()')->vals(['code' => $code])->applyTo($form['l']);
    // Not executable: CSS selectors and JSON-encoded values.
    // ok: drupal-htmx-js-from-request
    (new Htmx())->target($code)->select($code)->applyTo($form['m']);
    // on(), trigger() and confirm() of other objects.
    // ok: drupal-htmx-js-from-request
    $this->emitter->on('click', $code);
    // ok: drupal-htmx-js-from-request
    $this->eventDispatcher->trigger($code);
    $dialog = new ConfirmDialog();
    // ok: drupal-htmx-js-from-request
    $dialog->confirm($code);
  }

  // confirm(): htmx 4 runs the message only when it starts with `js:` or `javascript:`
  // (case-sensitive, not trimmed). Fixed text in front that cannot start either keeps it text.
  public function htmxConfirm(array &$form, Request $request, FormStateInterface $form_state) {
    $code = $request->query->get('code');
    // ok: drupal-htmx-js-from-request
    (new Htmx())->confirm('Delete ' . $form_state->getValue('title') . '?')->applyTo($form['a']);
    // ok: drupal-htmx-js-from-request
    (new Htmx())->confirm("Delete {$form_state->getValue('title')}?")->applyTo($form['b']);
    // ok: drupal-htmx-js-from-request
    (new Htmx())->confirm("Delete $code?", Htmx::INHERITED)->applyTo($form['c']);
    // ok: drupal-htmx-js-from-request
    (new Htmx())->confirm(' js:' . $code)->applyTo($form['d']);
    // ok: drupal-htmx-js-from-request
    (new Htmx())->confirm('JS:' . $code)->applyTo($form['e']);
    // ok: drupal-htmx-js-from-request
    (new Htmx())->confirm('jsx ' . $code)->applyTo($form['f']);
    $hx = new Htmx();
    // ok: drupal-htmx-js-from-request
    $hx->confirm('Remove ' . $code, Htmx::NO_MODIFIER);
    // Fixed text that can still begin `js:` or `javascript:`, or none at all.
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm($form_state->getValue('title'))->applyTo($form['g']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm('j' . $code)->applyTo($form['h']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm('js' . $code)->applyTo($form['i']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm('java' . $code)->applyTo($form['j']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm('' . $code)->applyTo($form['k']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm('js:' . $code)->applyTo($form['l']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm("j{$code}")->applyTo($form['m']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm("\x6As:" . $code)->applyTo($form['n']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm($code . ' will be deleted')->applyTo($form['o']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm($code . 'Delete ' . $code)->applyTo($form['p']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm('Delete ' ? 'x' : $code)->applyTo($form['q']);
    // Fixed text further inside the message, or a message built in a variable first.
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm($code ?: 'Delete ' . $code)->applyTo($form['s']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm($code . ('Delete ' . $code))->applyTo($form['t']);
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm($code . "Delete {$code}")->applyTo($form['u']);
    $message = 'Delete ' . $code;
    // ruleid: drupal-htmx-js-from-request
    $hx->confirm($message);
    // APPEND puts the message after the parent's hx-confirm, which may be a script.
    // ruleid: drupal-htmx-js-from-request
    (new Htmx())->confirm('Delete ' . $code, Htmx::APPEND)->applyTo($form['r']);
    // ruleid: drupal-htmx-js-from-request
    $hx->confirm('Remove ' . $code, $modifiers);
  }

}

// Raw route parameters through the route match are input too.
class RawRouteParameterFixture {

  public function download() {
    // ruleid: drupal-path-traversal-from-request
    return readfile('/var/data/' . $this->routeMatch->getRawParameter('file'));
  }

  public function lookup() {
    $raw = $this->routeMatch->getRawParameters();
    // ruleid: drupal-sqli-from-request
    return $this->database->query("SELECT 1 FROM {t} WHERE a = '" . $raw->get('slug') . "'");
  }

}

// An integer cast in a redirect target cannot name another host.
class RedirectCastFixture {

  public function go($request) {
    // ok: drupal-open-redirect-from-request
    return new TrustedRedirectResponse('/node/' . (int) $request->query->get('id'));
  }

  public function goFull($request) {
    // ok: drupal-open-redirect-from-request
    return new TrustedRedirectResponse('https://example.com/node/' . intval($request->query->get('id')) . '/edit');
  }

  // A cast cleans the value for this rule wherever it stands; a number in the host position is
  // drupal-open-redirect-numeric-host (drupal-php-hardening.yml).
  public function goStored($request) {
    $id = (int) $request->query->get('id');
    // ok: drupal-open-redirect-from-request
    $a = new TrustedRedirectResponse('/node/' . $id);
    // ok: drupal-open-redirect-from-request
    $b = new TrustedRedirectResponse('/node/' . (int) $request->query->get('nid') . '/revisions/' . (int) $request->query->get('vid'));
    // ok: drupal-open-redirect-from-request
    $c = new TrustedRedirectResponse(sprintf('/node/%d', (int) $request->query->get('nid')));
    // ok: drupal-open-redirect-from-request
    return new TrustedRedirectResponse((int) $request->query->get('ip') . '/x');
  }

}
