<?php

// More fixtures for rules/drupal-php-taint.yml, written the way most Drupal code is: with
// upper-case TRUE / FALSE and PHP 8 `match`. Semgrep's results in a file that contains them
// differ from those in drupal-php-taint.php, so both files are kept (see README, "Things that
// cost time here"). Both engines pick up every `drupal-php-taint.*.php` next to the rules.
// `ruleid:` marks the line below that the rule must report, `ok:` a line it must not.
// Deliberately insecure examples used only as test input; never executed or loaded by Drupal.

use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class TaintQueryFixture {

  const OPERATORS = ['=', '<>', '<', '>'];

  // The condition() operator reaches the SQL as it is: "= 1 OR pass LIKE" compiles to
  // `"status" = 1 OR PASS LIKE :placeholder`.
  public function conditionOperator(Request $request) {
    $op = $request->query->get('op');
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->fields('u', ['uid'])->condition('status', 1, $op)->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(TRUE)->condition('title', 'x', $_GET['op'], 'en')->execute();
    // ok: drupal-sqli-from-request, drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('status', $request->query->get('status'), '=')->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->accessCheck(TRUE)->groupBy('uid')->conditionAggregate('nid', 'COUNT', 1, $op)->execute();
    // ruleid: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->groupBy('n.uid')->havingCondition('cnt', 1, $op)->execute();
    $fn = $request->query->get('fn');
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->accessCheck(TRUE)->groupBy('uid')->conditionAggregate('nid', $fn, 1)->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->accessCheck(TRUE)->groupBy('uid')->aggregate('nid', $fn)->execute();
    // ruleid: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->accessCheck(TRUE)->groupBy('uid')->sortAggregate('nid', $fn, 'DESC')->execute();
    $by_match = match ($fn) {
      'max' => 'MAX',
      default => 'COUNT',
    };
    // ok: drupal-sqli-from-request
    $this->entityTypeManager->getStorage('node')->getAggregateQuery()->accessCheck(TRUE)->groupBy('uid')->aggregate('nid', $by_match)->execute();
    $min = match ($request->query->get('min')) {
      'many' => 10,
      default => 1,
    };
    // ok: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->groupBy('n.uid')->having('COUNT(n.nid) > ' . $min)->execute();
  }

  // Allow-list guards are still reported, on purpose (a false positive to dismiss).
  public function conditionOperatorAllowList(Request $request) {
    $op = $request->query->get('op');
    if (!in_array($op, ['=', '<>', '<', '>'], TRUE)) {
      throw new \InvalidArgumentException('Invalid operator.');
    }
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
  }

  public function conditionOperatorGuards(Request $request) {
    $op = $request->query->get('op');
    if (in_array($op, self::OPERATORS, TRUE)) {
      // ruleid: drupal-sqli-from-request
      $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    }
    $op2 = $request->query->get('op2');
    if (!in_array($op2, ['=', '<>'], TRUE)) {
      return [];
    }
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, $op2)->execute();
    $op3 = $request->query->get('op3');
    if (!in_array($op3, ['=', '<>'], TRUE)) {
      return new JsonResponse(['error' => 'Invalid operator.'], 400);
    }
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, $op3)->execute();
    // ruleid: drupal-sqli-from-request
    return $this->database->select('users_field_data', 'u')->condition('status', 1, in_array($op, ['=', '<>'], TRUE) ? $op : '=')->execute();
  }

  // Not even a guard: a deny-list, an ignored result, the failing branch, a list from the request.
  public function conditionOperatorNotAGuard(Request $request) {
    $op = $request->query->get('op');
    if (in_array($op, ['UNION', 'OR'], TRUE)) {
      return [];
    }
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    in_array($op, ['=', '<>'], TRUE);
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    if (!in_array($op, ['=', '<>'], TRUE)) {
      // ruleid: drupal-sqli-from-request
      $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    }
    if (in_array($op, $request->query->all(), TRUE)) {
      // ruleid: drupal-sqli-from-request
      $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    }
    if (in_array($op, ['=', $request->query->get('extra')], TRUE)) {
      // ruleid: drupal-sqli-from-request
      $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
    }
    $other = $request->query->get('other');
    // ruleid: drupal-sqli-from-request
    return $this->database->select('users_field_data', 'u')->condition('status', 1, in_array($op, ['='], TRUE) ? $op : $other)->execute();
  }

  public function conditionOperatorLoose(Request $request) {
    $op = $request->query->get('op');
    if (!in_array($op, ['=', '<>'], FALSE)) {
      return [];
    }
    // ruleid: drupal-sqli-from-request
    return $this->database->select('users_field_data', 'u')->condition('status', 1, $op)->execute();
  }

  public function conditionOperatorMatch(Request $request) {
    $op = match ($request->query->get('op')) {
      'gt' => '>',
      'lt' => '<',
      default => '=',
    };
    // ok: drupal-sqli-from-request
    $this->database->select('node_field_data', 'n')->condition('created', 0, $op)->execute();
  }

  public function queryIdentifier(Request $request) {
    $field = $request->query->get('field');
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('user')->getQuery()->accessCheck(TRUE)->sort($field, 'DESC')->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->fields('u', ['uid'])->orderBy($field)->execute();
    // ruleid: drupal-sqli-from-request, drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(TRUE)->condition($field, 1, $request->query->get('op'))->execute();
    // ok: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(TRUE)->sort('created', $request->query->get('dir'))->execute();
  }

  public function queryIdentifierAllowList(Request $request) {
    $field = $request->query->get('field');
    if (!in_array($field, ['name', 'created'], TRUE)) {
      $field = 'name';
    }
    // ruleid: drupal-query-identifier-from-request
    $this->database->select('users_field_data', 'u')->orderBy($field, 'ASC')->execute();
    $sort = match ($request->query->get('sort')) {
      'newest' => 'created',
      default => 'name',
    };
    // ok: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('user')->getQuery()->accessCheck(TRUE)->sort($sort)->execute();
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    // ruleid: drupal-sqli-from-request
    $this->database->select('users_field_data', 'u')->condition('created', $form_state->getValue('since'), $form_state->getValue('operator'))->execute();
    // ruleid: drupal-query-identifier-from-request
    $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(TRUE)->sort($form_state->getValue('sort'))->execute();
  }

}
