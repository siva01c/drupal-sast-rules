<?php

// Fixtures for rules/drupal-php-review.yml.
// `ruleid:` marks the line below that the rule must report, `ok:` a line it must not.
//   semgrep --test rules/
// Test input for the rules only; never executed or loaded by Drupal.

use Drupal\Core\StringTranslation\PluralTranslatableMarkup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;

class NodeListingFixture {

  const LABEL = 'Constant label';

  public function chainedWithoutStatus() {
    // ruleid: drupal-node-query-without-status-condition
    $nids = \Drupal::entityQuery('node')->accessCheck(TRUE)->condition('type', 'article')->execute();
    return $nids;
  }

  public function chainedWithStatus() {
    // ok: drupal-node-query-without-status-condition
    $nids = \Drupal::entityQuery('node')->accessCheck(TRUE)->condition('status', 1)->execute();
    return $nids;
  }

  public function storageWithoutStatus($type) {
    // ruleid: drupal-node-query-without-status-condition
    $query = $this->entityTypeManager->getStorage('node')->getQuery();
    $query->accessCheck(TRUE);
    if ($type) {
      $query->condition('type', $type);
    }
    return $query->execute();
  }

  public function storageWithStatusInBranch($published) {
    // ok: drupal-node-query-without-status-condition
    $query = $this->entityTypeManager->getStorage('node')->getQuery();
    $query->accessCheck(TRUE);
    if ($published) {
      $query->condition('n.status', NodeInterface::PUBLISHED);
    }
    return $query->execute();
  }

  public function storageVariableDefaultAccessCheck() {
    $storage = $this->entityTypeManager->getStorage('node');
    // ruleid: drupal-node-query-without-status-condition
    $query = $storage->getQuery()
      ->accessCheck()
      ->sort('created', 'DESC')
      ->range(0, 10);
    return $query->execute();
  }

  public function nodeStorageReturnedWithStatus() {
    // ok: drupal-node-query-without-status-condition
    return $this->nodeStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', NodeInterface::PUBLISHED)
      ->execute();
  }

  public function nodeStorageLowerCaseTrue() {
    // ruleid: drupal-node-query-without-status-condition
    return $this->nodeStorage->getQuery()
      ->accessCheck(true)
      ->execute();
  }

  public function moderationState() {
    // ok: drupal-node-query-without-status-condition
    return $this->nodeStorage->getQuery()->accessCheck(TRUE)->condition('moderation_state', 'published')->execute();
  }

  public function conditionGroup($uid) {
    // ok: drupal-node-query-without-status-condition
    $query = $this->nodeStorage->getQuery()->accessCheck(TRUE);
    $group = $query->orConditionGroup()
      ->condition('status', 1)
      ->condition('uid', $uid);
    $query->condition($group);
    return $query->execute();
  }

  public function aggregateCount() {
    // ruleid: drupal-node-query-without-status-condition
    return \Drupal::entityQueryAggregate('node')->accessCheck(TRUE)->aggregate('nid', 'COUNT')->execute();
  }

  public function revisionIds($nid) {
    // ok: drupal-node-query-without-status-condition
    return $this->nodeStorage->getQuery()->accessCheck(TRUE)->allRevisions()->condition('nid', $nid)->execute();
  }

  public function revisionsAndListing($nid): array {
    // ok: drupal-node-query-without-status-condition
    $revisions = $this->nodeStorage->getQuery()->accessCheck(TRUE)->allRevisions()->condition('nid', $nid)->execute();
    // ruleid: drupal-node-query-without-status-condition
    $latest = $this->nodeStorage->getQuery()->accessCheck(TRUE)->range(0, 10)->execute();
    return [$revisions, $latest];
  }

  public function accessCheckDisabled() {
    // accessCheck(FALSE) is reported by drupal-entity-query-access-check-disabled.
    // ok: drupal-node-query-without-status-condition
    return $this->nodeStorage->getQuery()->accessCheck(FALSE)->execute();
  }

  public function unpublishedOnly(): array {
    // ruleid: drupal-node-query-without-status-condition
    return $this->nodeStorage->getQuery()->accessCheck(TRUE)->condition('status', 0)->execute();
  }

  public function notPublishedConstant(): array {
    // ruleid: drupal-node-query-without-status-condition
    $query = $this->nodeStorage->getQuery()->accessCheck(TRUE);
    $query->condition('status', NodeInterface::NOT_PUBLISHED);
    return $query->execute();
  }

  public function draftModerationState(): array {
    // ruleid: drupal-node-query-without-status-condition
    return $this->nodeStorage->getQuery()->accessCheck(TRUE)->condition('moderation_state', 'draft')->execute();
  }

  public function statusOnAnotherQuery(): array {
    // ruleid: drupal-node-query-without-status-condition
    $nodes = \Drupal::entityQuery('node')->accessCheck(TRUE);
    $users = $this->userStorage->getQuery()->accessCheck(TRUE);
    $users->condition('status', 1);
    return [$nodes->execute(), $users->execute()];
  }

  public function publishedValues(): array {
    // ok: drupal-node-query-without-status-condition
    $a = $this->nodeStorage->getQuery()->accessCheck(TRUE)->condition('status', TRUE)->execute();
    // ok: drupal-node-query-without-status-condition
    $b = $this->nodeStorage->getQuery()->accessCheck(TRUE)->condition('status', '1')->execute();
    // ok: drupal-node-query-without-status-condition
    $c = $this->nodeStorage->getQuery()->accessCheck(TRUE)->condition('status', \Drupal\node\NodeInterface::PUBLISHED)->execute();
    // ok: drupal-node-query-without-status-condition
    $query = $this->nodeStorage->getQuery();
    $query->accessCheck(TRUE)->range(0, 5)->condition('status', 1);
    return [$a, $b, $c, $query->execute()];
  }

  public function publishedValuesOnVariable(): array {
    // ok: drupal-node-query-without-status-condition
    $a = $this->nodeStorage->getQuery();
    $a->accessCheck(TRUE)->condition('status', TRUE);
    // ok: drupal-node-query-without-status-condition
    $b = $this->nodeStorage->getQuery();
    $b->accessCheck(TRUE)->condition('status', '1');
    // ok: drupal-node-query-without-status-condition
    $c = $this->nodeStorage->getQuery();
    $c->accessCheck(TRUE)->condition('moderation_state', 'published');
    return [$a->execute(), $b->execute(), $c->execute()];
  }

  public function typedSignature(string $type): array {
    // ruleid: drupal-node-query-without-status-condition
    return $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(TRUE)->condition('type', $type)->execute();
  }

  public function separateRevisionCall(int $nid): array {
    // ok: drupal-node-query-without-status-condition
    $query = $this->nodeStorage->getQuery()->accessCheck(TRUE);
    $query->allRevisions();
    return $query->condition('nid', $nid)->execute();
  }

  public function statusInClosure(): callable {
    return function () {
      // ok: drupal-node-query-without-status-condition
      $query = \Drupal::entityQuery('node')->accessCheck(TRUE);
      return $query->condition('status', 1)->execute();
    };
  }

  public function statusInLoopHeader(): array {
    $ids = [];
    // ok: drupal-node-query-without-status-condition
    foreach (\Drupal::entityQuery('node')->accessCheck(TRUE)->condition('status', 1)->execute() as $nid) {
      $ids[] = $nid;
    }
    return $ids;
  }

  public function otherStaticFactory() {
    // ok: drupal-node-query-without-status-condition
    return QueryFactory::entityQuery('node')->accessCheck(TRUE)->execute();
  }

  public function otherEntityType() {
    // ok: drupal-node-query-without-status-condition
    return $this->entityTypeManager->getStorage('user')->getQuery()->accessCheck(TRUE)->execute();
  }

  public function selectWithoutTagOrStatus() {
    // ruleid: drupal-node-select-without-access-tag
    $query = $this->database->select('node_field_data', 'n');
    $query->fields('n', ['nid', 'title']);
    $query->condition('n.type', 'article');
    return $query->execute()->fetchAllKeyed();
  }

  public function selectChainedWithoutTagOrStatus() {
    // ruleid: drupal-node-select-without-access-tag
    return \Drupal::database()->select('node', 'n')->fields('n', ['nid'])->execute()->fetchCol();
  }

  public function selectWithTag() {
    // ok: drupal-node-select-without-access-tag
    $query = $this->database->select('node_field_data', 'n')
      ->fields('n', ['nid', 'title'])
      ->addTag('node_access');
    return $query->execute()->fetchAllKeyed();
  }

  public function selectWithStatusInLoop() {
    $titles = [];
    // ok: drupal-node-select-without-access-tag
    foreach ($this->database->select('node_field_data', 'n')->fields('n', ['title'])->condition('n.status', 1)->execute() as $row) {
      $titles[] = $row->title;
    }
    return $titles;
  }

  public function selectWithTagLater() {
    // ok: drupal-node-select-without-access-tag
    $query = $this->database->select('node_field_data', 'n');
    $query->fields('n', ['nid']);
    $query->addTag('node_access');
    return $query->execute()->fetchCol();
  }

  public function selectReturnedWithStatus(): array {
    // ok: drupal-node-select-without-access-tag
    return $this->database->select('node_field_data', 'n')->fields('n', ['nid'])->condition('status', 1)->execute()->fetchCol();
  }

  public function selectTagInChain(): array {
    // ok: drupal-node-select-without-access-tag
    return $this->database->select('node', 'n')->fields('n', ['nid'])->addTag('node_access')->execute()->fetchCol();
  }

  public function selectUnpublished(): array {
    // ruleid: drupal-node-select-without-access-tag
    return $this->database->select('node_field_data', 'n')->fields('n', ['nid'])->condition('n.status', 0)->execute()->fetchCol();
  }

  public function selectStatusOnAnotherQuery(): array {
    // ruleid: drupal-node-select-without-access-tag
    $nodes = $this->database->select('node_field_data', 'n')->fields('n', ['nid']);
    $users = $this->database->select('users_field_data', 'u')->fields('u', ['uid']);
    $users->condition('u.status', 1);
    return [$nodes->execute()->fetchCol(), $users->execute()->fetchCol()];
  }

  public function selectStatusTrueOnVariable(): array {
    // ok: drupal-node-select-without-access-tag
    $query = $this->database->select('node_field_data', 'n');
    $query->fields('n', ['nid'])->condition('n.status', TRUE);
    return $query->execute()->fetchCol();
  }

  public function selectPublishedValues(): array {
    // ok: drupal-node-select-without-access-tag
    $a = $this->database->select('node_field_data', 'n')->fields('n', ['nid'])->condition('n.status', TRUE)->execute()->fetchCol();
    // ok: drupal-node-select-without-access-tag
    $b = $this->database->select('node_field_data', 'n')->fields('n', ['nid'])->condition('n.status', '1')->execute()->fetchCol();
    // ok: drupal-node-select-without-access-tag
    $c = $this->database->select('node_field_data', 'n')->fields('n', ['nid'])->condition('n.status', NodeInterface::PUBLISHED)->execute()->fetchCol();
    // ok: drupal-node-select-without-access-tag
    $d = $this->database->select('node_field_data', 'n');
    $d->fields('n', ['nid'])->condition('n.status', 1);
    // ok: drupal-node-select-without-access-tag
    $e = $this->database->select('node_field_data', 'n');
    $e->fields('n', ['nid'])->condition('n.status', '1');
    // ok: drupal-node-select-without-access-tag
    $f = $this->database->select('node_field_data', 'n');
    $f->condition('n.status', NodeInterface::PUBLISHED);
    return [$a, $b, $c, $d->execute()->fetchCol(), $e->execute()->fetchCol(), $f->execute()->fetchCol()];
  }

  public function selectOtherTable() {
    // ok: drupal-node-select-without-access-tag
    return $this->database->select('users_field_data', 'u')->fields('u', ['uid'])->execute()->fetchCol();
  }

}

function fixture_recent_nodes() {
  // ruleid: drupal-node-query-without-status-condition
  $nids = \Drupal::entityQuery('node')->accessCheck(TRUE)->range(0, 5)->execute();
  return $nids;
}

class TranslationFixture {

  const LABEL = 'Constant label';

  public function translate($name, $label, array $definition, array $labels, $count, $request, $form_state) {
    // ruleid: drupal-translation-string-not-literal
    $a = $this->t($label);
    // ruleid: drupal-translation-string-not-literal
    $b = t($definition['label']);
    // ruleid: drupal-translation-string-not-literal
    $c = new TranslatableMarkup($this->label);
    // ruleid: drupal-translation-string-not-literal
    $d = t(sprintf('Hello %s', $name));
    // ruleid: drupal-translation-string-not-literal
    $e = $this->formatPlural($count, $label, '@count items');
    // ruleid: drupal-translation-string-not-literal
    $f = $this->formatPlural($count, '1 item', $label);
    // ruleid: drupal-translation-string-not-literal
    $g = new PluralTranslatableMarkup($count, $label, '@count items');
    // ruleid: drupal-translation-string-not-literal
    $h = $this->t($this->entity->label());
    // ok: drupal-translation-string-not-literal
    $i = $this->t('Hello @name', ['@name' => $name]);
    // ok: drupal-translation-string-not-literal
    $j = $this->t("Hello world");
    // ok: drupal-translation-string-not-literal
    $k = $this->formatPlural($count, '1 item', '@count items');
    // Neither text is a literal: reported once, at the singular.
    // ruleid: drupal-translation-string-not-literal
    $k2 = $this->formatPlural($count, $labels['singular'], $labels['plural']);
    // ok: drupal-translation-string-not-literal
    $l = $this->t($count ? 'Yes' : 'No');
    // A constant and a variable that holds a literal are literals to both engines.
    // ok: drupal-translation-string-not-literal
    $m = t(self::LABEL);
    $message = 'Fixed text';
    // ok: drupal-translation-string-not-literal
    $n = t($message);
    // Concatenation and interpolation in t() / TranslatableMarkup:
    // drupal-translation-string-built-at-runtime.
    // ok: drupal-translation-string-not-literal
    $o = $this->t('Hello ' . $name);
    // ok: drupal-translation-string-not-literal
    $p = $this->t("Hello $name");
    // ok: drupal-translation-string-not-literal
    $q = $this->t("Hello {$name}");
    // Request and form values read in the call: drupal-translation-string-from-request.
    // ok: drupal-translation-string-not-literal
    $r = $this->t($request->query->get('label'));
    // ok: drupal-translation-string-not-literal
    $s = $this->t($form_state->getValue('label'));
    // Every call, with its exclusions.
    // ok: drupal-translation-string-not-literal
    $u1 = $this->t($count ? 'One' : 'Many', []);
    // ok: drupal-translation-string-not-literal
    $u2 = t('Hello ' . $name);
    // ok: drupal-translation-string-not-literal
    $u3 = t($count ? 'Yes' : 'No');
    // ok: drupal-translation-string-not-literal
    $u4 = new TranslatableMarkup('Literal text');
    // ok: drupal-translation-string-not-literal
    $u5 = new TranslatableMarkup('Item ' . $name);
    // ok: drupal-translation-string-not-literal
    $u6 = new TranslatableMarkup($count ? 'Yes' : 'No');
    // ok: drupal-translation-string-not-literal
    $u6b = new TranslatableMarkup("Item {$name}");
    // ok: drupal-translation-string-not-literal
    $u6c = t("Hello $name");
    // ok: drupal-translation-string-not-literal
    $u6d = t($request->query->get('label'));
    // ok: drupal-translation-string-not-literal
    $u6e = new TranslatableMarkup($form_state->getValue('label'));
    // ok: drupal-translation-string-not-literal
    $u7 = new PluralTranslatableMarkup($count, '1 item', '@count items');
    // ruleid: drupal-translation-string-not-literal
    $u8 = new PluralTranslatableMarkup($count, '1 item of ' . $name, '@count items');
    // ok: drupal-translation-string-not-literal
    $u9 = new PluralTranslatableMarkup($count, $count ? 'a' : 'b', '@count items');
    // ruleid: drupal-translation-string-not-literal
    $u10 = new PluralTranslatableMarkup($count, '1 item', $label);
    // ruleid: drupal-translation-string-not-literal
    $u11 = new PluralTranslatableMarkup($count, '1 item', '@count items of ' . $name);
    // ok: drupal-translation-string-not-literal
    $u12 = new PluralTranslatableMarkup($count, '1 item', $count ? 'a' : 'b');
    // ruleid: drupal-translation-string-not-literal
    $u13 = $this->formatPlural($count, '1 item of ' . $name, '@count items');
    // ok: drupal-translation-string-not-literal
    $u14 = $this->formatPlural($count, $count ? 'a' : 'b', '@count items');
    // ruleid: drupal-translation-string-not-literal
    $u15 = $this->formatPlural($count, '1 item', '@count items of ' . $name);
    // ok: drupal-translation-string-not-literal
    $u16 = $this->formatPlural($count, '1 item', $count ? 'a' : 'b');
    // No existing rule covers these: reported here.
    // ruleid: drupal-translation-string-not-literal
    $v1 = new PluralTranslatableMarkup($count, "1 item of $name", '@count items');
    // ruleid: drupal-translation-string-not-literal
    $v2 = $this->formatPlural($count, '1 item', "@count items of {$name}");
    // ruleid: drupal-translation-string-not-literal
    $v3 = new PluralTranslatableMarkup($count, $request->query->get('one'), '@count items');
    // ok: drupal-translation-string-not-literal
    $v4 = $this->formatPlural($count, $request->query->get('one'), '@count items');
    // ok: drupal-translation-string-not-literal
    $v5 = $this->formatPlural($count, '1 item', $form_state->getValue('many'));
    // A field value is not a form value.
    // ruleid: drupal-translation-string-not-literal
    $t = $this->t($this->entity->get('field_label')->getValue());
  }

}
