<?php

/**
 * @file
 * More fixtures for rules/drupal-php.yml, written with PHP 8.4 and 8.5 syntax
 * (Drupal 12 requires PHP 8.5) and a hook class (`#[Hook]`, core's way since
 * Drupal 11.1). Both engines pick up every `drupal-php.*.php` next to the rules.
 *
 * The point is the parser. The `ruleid:` lines are written in or next to each
 * construct, so a statement the engine no longer understands loses its finding
 * and fails the test. The test does not see a parse error as such: an engine
 * recovers from one and keeps matching the rest of the file (check the scan's
 * `errors` for that). `ruleid:` marks the line below that the rule must report,
 * `ok:` a line it must not.
 *
 * Deliberately insecure examples used only as test input; never loaded by Drupal.
 */

namespace Drupal\fixture\Hook;

use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Property hooks and asymmetric visibility (PHP 8.4).
 */
class Label {

  // Asymmetric visibility on properties. (Semgrep 1.182.1 does not parse it on a promoted
  // constructor parameter, `public private(set) Connection $database`: not used here.)
  public private(set) string $raw = '';

  public protected(set) array $items = [];

  public function __construct(protected Connection $database) {}

  // A property with get and set hooks, and a virtual property. Semgrep 1.182.1 parses hooks
  // but does not look inside their bodies (Opengrep 2.2.0 does), so they hold no findings.
  public string $text {
    get => $this->text;
    set (string $value) {
      $this->text = trim($value);
    }
  }

  public array $build {
    get {
      return ['#plain_text' => $this->text];
    }
  }

  public function debug() {
    // ruleid: drupal-debug-output
    dpm($this->text);
    // ruleid: drupal-xss-markup-unescaped
    return ['#markup' => $this->raw];
  }

  public function find(string $title) {
    // ruleid: drupal-sqli-concatenated-query
    return $this->database->query("SELECT nid FROM {node_field_data} WHERE title = '" . $title . "'");
  }

}

/**
 * The pipe operator (PHP 8.5) and `new` without parentheses (PHP 8.4).
 */
class Pipeline {

  use StringTranslationTrait;

  public function piped(string $title) {
    $clean = $title |> trim(...) |> strtoupper(...);
    // ruleid: drupal-xss-markup-unescaped
    $build['title'] = ['#markup' => $clean];
    // ruleid: drupal-xss-markup-unescaped
    $build['inline'] = ['#markup' => $title |> trim(...)];
    // ok: drupal-xss-markup-unescaped
    $build['static'] = ['#markup' => $this->t('Static text')];
    return $build;
  }

  public function chained(string $raw) {
    $length = new \ArrayObject([$raw])->count();
    // ruleid: drupal-xss-markup-create
    $markup = Markup::create(new Formatter()->format($raw));
    // ok: drupal-xss-markup-create
    $constant = Markup::create('<em>constant</em>');
    // ruleid: drupal-debug-output
    var_dump($length);
    return [$markup, $constant];
  }

  // PHP 8.5: `#[\NoDiscard]`. (Semgrep 1.182.1 does not parse PHP 8.5's `clone($object,
  // [...])` with new property values or the `(void)` cast: not used here.)
  #[\NoDiscard]
  public function destination(): string {
    // ruleid: drupal-debug-output
    var_dump($this);
    // ruleid: drupal-superglobal-access
    return $_GET['destination'] ?? '';
  }

}

/**
 * Hooks as class methods (`src/Hook/*.php`): the rules see them as any method.
 */
class FixtureHooks {

  public function __construct(protected Connection $database) {}

  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    // ruleid: drupal-static-call-in-di-class
    $account = \Drupal::currentUser();
    // ruleid: drupal-xss-markup-unescaped
    $form['help']['#markup'] = $form_state->getValue('help');
    // ok: drupal-xss-markup-unescaped
    $form['note']['#markup'] = $this->t('Read the @name guide.', ['@name' => $form_id]);
  }

  #[Hook('node_presave', order: \Drupal\Core\Hook\Order\Order::First)]
  public function nodePresave($node): void {
    // ruleid: drupal-sqli-concatenated-query
    $this->database->query('DELETE FROM {fixture} WHERE nid = ' . $node->id());
  }

}
