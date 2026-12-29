<?php

/**
 * @file
 * Test fixture for rules/drupal-php-routes.yml: run with `semgrep --test rules/`.
 *
 * Every `ruleid:` comment marks the next line as a line the rule must report,
 * every `ok:` comment marks the next line as one it must not report. A finding
 * is reported on the first line of the attribute (`#[Route(`).
 *
 * Deliberately insecure examples used only as test input; never loaded by Drupal.
 */

namespace Drupal\fixture\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\Attribute\Route;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route as SymfonyRoute;

/**
 * Access requirements: drupal-route-without-access-check-attribute.
 */
class AccessController extends ControllerBase {

  // ruleid: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/open', name: 'fixture.open')]
  public function open() {
    return [];
  }

  // ruleid: drupal-route-without-access-check-attribute
  #[Route(
    path: '/fixture/toggle',
    name: 'fixture.toggle',
    requirements: [
      '_csrf_token' => 'TRUE',
      '_format' => 'json',
    ],
  )]
  public function csrfOnly() {
    return [];
  }

  // ok: drupal-route-without-access-check-attribute
  #[Route(
    path: '/fixture/{node}/report',
    name: 'fixture.report',
    title: new TranslatableMarkup('Report'),
    requirements: [
      'node' => '\d+',
      '_custom_access' => '\Drupal\fixture\Access\ReportAccess::access',
    ],
    options: ['_admin_route' => TRUE],
  )]
  public function report() {
    return [];
  }

  // ok: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/node/{node}', name: 'fixture.node', requirements: ['_entity_access' => 'node.view'])]
  public function entity() {
    return [];
  }

  // ok: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/public', name: 'fixture.public', requirements: ["_access" => "TRUE"])]
  public function publicPage() {
    return [];
  }

  // Core and contrib access checks with their own key.
  // ok: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/register', name: 'fixture.register', requirements: ['_access_user_register' => 'TRUE'])]
  public function register() {
    return [];
  }

  // ok: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/group/{group}', name: 'fixture.group', requirements: ['_group_permission' => 'view group'])]
  public function group() {
    return [];
  }

  // ruleid: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/format', name: 'fixture.format', requirements: ['_format' => 'json'])]
  public function onlyFormat() {
    return [];
  }

  // The fully-qualified attribute classes, Drupal's and Symfony's (positional path and name).
  // ruleid: drupal-route-without-access-check-attribute
  #[\Drupal\Core\Routing\Attribute\Route(path: '/fixture/fqcn', name: 'fixture.fqcn')]
  public function fullyQualified() {
    return [];
  }

  // ruleid: drupal-route-without-access-check-attribute
  #[\Symfony\Component\Routing\Attribute\Route('/fixture/symfony', 'fixture.symfony')]
  public function symfony() {
    return [];
  }

  // ok: drupal-route-without-access-check-attribute
  #[\Symfony\Component\Routing\Attribute\Route('/fixture/symfony-ok', 'fixture.symfony_ok', requirements: ['_permission' => 'access content'])]
  public function symfonyWithPermission() {
    return [];
  }

  // Requirements as the third positional argument (path, name, requirements, options).
  // ok: drupal-route-without-access-check-attribute
  #[\Symfony\Component\Routing\Attribute\Route('/fixture/positional', 'fixture.positional', ['_permission' => 'access content'])]
  public function positional() {
    return [];
  }

  // ruleid: drupal-route-without-access-check-attribute
  #[Route('/fixture/positional-open', 'fixture.positional_open', ['_format' => 'json'])]
  public function positionalOpen() {
    return [];
  }

  // An alias that ends in Route.
  // ruleid: drupal-route-without-access-check-attribute
  #[SymfonyRoute(path: '/fixture/alias', name: 'fixture.alias')]
  public function alias() {
    return [];
  }

  // Two routes on one method: each attribute is its own route.
  // ruleid: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/one', name: 'fixture.one')]
  // ok: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/two', name: 'fixture.two', requirements: ['_permission' => 'access content'])]
  public function twoRoutes() {
    return [];
  }

  // A route attribute grouped with another attribute, and a title closure (Drupal 12).
  // ruleid: drupal-route-without-access-check-attribute
  #[Route(path: '/fixture/grouped/{node}', name: 'fixture.grouped', title: static function ($node) {
    return new TranslatableMarkup('Node @id', ['@id' => $node]);
  }), \Deprecated]
  public function grouped($node) {
    return [];
  }

  public function notRoutes(Request $request) {
    // A Route object built in a route subscriber, and links to routes, are not attributes.
    // ok: drupal-route-without-access-check-attribute
    $route = new \Symfony\Component\Routing\Route('/fixture/subscriber');
    // ok: drupal-route-without-access-check-attribute
    $url = Url::fromRoute('fixture.open');
    // ok: drupal-route-without-access-check-attribute
    $other = $this->getRoute('fixture.open');
    return [$route, $url, $other];
  }

}

/**
 * A class attribute on a controller sets defaults for its method routes; it is not a route.
 */
// ok: drupal-route-without-access-check-attribute
#[Route(path: '/fixture/prefixed', name: 'fixture.prefixed.', requirements: ['_permission' => 'administer fixture'])]
final class PrefixedController extends ControllerBase {

  /**
   * {@inheritdoc}
   *
   * The permission comes from the class attribute; a docblock's braces don't hide it.
   */
  // ok: drupal-route-without-access-check-attribute
  #[Route(path: '/list', name: 'list')]
  public function list() {
    // A brace in a string, balanced: {not code}.
    return ['#markup' => '{list}'];
  }

  // ok: drupal-route-without-access-check-attribute
  #[Route(path: '/{id}', name: 'view', requirements: ['id' => '\d+'])]
  public function view($id) {
    return [];
  }

}

/**
 * A class attribute without an access requirement does not count for the methods.
 */
// ok: drupal-route-without-access-check-attribute
#[Route(path: '/fixture/prefix-only', name: 'fixture.prefix_only.', requirements: ['_format' => 'json'])]
class PrefixOnlyController extends ControllerBase {

  // ruleid: drupal-route-without-access-check-attribute
  #[Route(path: '/list', name: 'list')]
  public function list() {
    return [];
  }

}

/**
 * An invokable controller: its class attribute is the route.
 */
// ruleid: drupal-route-without-access-check-attribute
#[Route(path: '/fixture/invokable', name: 'fixture.invokable')]
class InvokableController {

  public function __invoke() {
    return [];
  }

}

/**
 * A form class: its attribute is a `_form` route.
 */
// ruleid: drupal-route-without-access-check-attribute
#[Route(path: '/fixture/settings', name: 'fixture.settings', title: new TranslatableMarkup('Settings'))]
class OpenSettingsForm extends ConfigFormBase {

  public function getFormId() {
    return 'fixture_open_settings';
  }

}

// ok: drupal-route-without-access-check-attribute, drupal-route-state-changing-without-csrf-attribute
#[Route(path: '/admin/config/fixture', name: 'fixture.admin_settings', methods: ['GET', 'POST'], requirements: ['_permission' => 'administer site configuration'])]
class AdminSettingsForm extends ConfigFormBase {

  public function getFormId() {
    return 'fixture_admin_settings';
  }

}

// A form that implements FormInterface without extending a base class.
// ok: drupal-route-state-changing-without-csrf-attribute, drupal-route-cookie-auth-state-changing-without-csrf-attribute
#[Route(path: '/fixture/plain-form', name: 'fixture.plain_form', methods: ['POST'], requirements: ['_user_is_logged_in' => 'TRUE'], options: ['_auth' => ['cookie']])]
class PlainForm implements FormInterface {

  public function getFormId() {
    return 'fixture_plain';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state) {}

  public function submitForm(array &$form, FormStateInterface $form_state) {}

}

// A form without a base class: its attribute is a `_form` route.
// ruleid: drupal-route-without-access-check-attribute
#[Route(path: '/fixture/plain-open-form', name: 'fixture.plain_open_form')]
class PlainOpenForm implements FormInterface {

  public function getFormId() {
    return 'fixture_plain_open';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state) {}

  public function submitForm(array &$form, FormStateInterface $form_state) {}

}

/**
 * CSRF on state-changing methods: drupal-route-state-changing-without-csrf-attribute
 * and drupal-route-cookie-auth-state-changing-without-csrf-attribute.
 */
class CsrfController extends ControllerBase {

  // ruleid: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/update', name: 'fixture.update', methods: ['POST'], requirements: ['_permission' => 'access content'])]
  public function update() {
    return [];
  }

  // ruleid: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/{id}', name: 'fixture.delete', methods: ['GET', 'DELETE'], requirements: ['_permission' => 'administer fixture'])]
  public function delete() {
    return [];
  }

  // The scalar form, in lower case, and the Symfony constant.
  // ruleid: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/fixture/scalar', name: 'fixture.scalar', methods: 'post', requirements: ['_permission' => 'access content'])]
  public function scalar() {
    return [];
  }

  // ruleid: drupal-route-state-changing-without-csrf-attribute
  #[\Symfony\Component\Routing\Attribute\Route('/fixture/constant', 'fixture.constant', requirements: ['_permission' => 'access content'], methods: [Request::METHOD_PATCH])]
  public function constant() {
    return [];
  }

  // Double quotes.
  // ruleid: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: "/fixture/double", name: "fixture.double", methods: "PUT", requirements: ["_permission" => "access content"])]
  public function doubleQuoted() {
    return [];
  }

  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: "/fixture/double-csrf", name: "fixture.double_csrf", methods: ["POST"], requirements: ["_permission" => "access content", "_csrf_token" => "TRUE"])]
  public function doubleQuotedCsrf() {
    return [];
  }

  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/fixture/scalar-get', name: 'fixture.scalar_get', methods: 'GET', requirements: ['_permission' => 'access content'])]
  public function scalarGet() {
    return [];
  }

  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/list', name: 'fixture.list', methods: ['GET', 'HEAD'], requirements: ['_permission' => 'access content'])]
  public function list() {
    return [];
  }

  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/save', name: 'fixture.save', methods: ['POST'], requirements: ['_permission' => 'administer fixture', '_csrf_request_header_token' => 'TRUE'])]
  public function save() {
    return [];
  }

  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route(
    path: '/fixture/toggle/{id}',
    name: 'fixture.toggle_id',
    methods: ['POST'],
    requirements: [
      '_permission' => 'administer fixture',
      '_csrf_token' => 'TRUE',
    ],
  )]
  public function toggle() {
    return [];
  }

  // Key or token authentication is not CSRF-prone.
  // ok: drupal-route-state-changing-without-csrf-attribute, drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/webhook', name: 'fixture.webhook', methods: ['POST'], requirements: ['_permission' => 'access content'], options: ['_auth' => ['key_auth']])]
  public function webhook() {
    return [];
  }

  // No `methods:`: every method is accepted, which the rule does not report.
  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/fixture/any', name: 'fixture.any', requirements: ['_permission' => 'access content'])]
  public function any() {
    return [];
  }

  // ruleid: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/cookie', name: 'fixture.cookie', methods: ['POST'], requirements: ['_permission' => 'access content'], options: ['_auth' => ['cookie']])]
  public function cookie() {
    return [];
  }

  // ruleid: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(
    path: '/api/fixture/mixed',
    name: 'fixture.mixed',
    methods: 'PATCH',
    requirements: ['_permission' => 'access content'],
    options: [
      '_auth' => ['key_auth', "cookie"],
    ],
  )]
  public function mixed() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/mixed-safe', name: 'fixture.mixed_safe', methods: ['POST'], requirements: ['_permission' => 'access content', '_csrf_request_header_token' => 'TRUE'], options: ['_auth' => ['key_auth', 'cookie']])]
  public function mixedSafe() {
    return [];
  }

  // ruleid: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/cookie-const', name: 'fixture.cookie_const', methods: [Request::METHOD_DELETE], requirements: ['_permission' => 'access content'], options: ['_auth' => ['cookie']])]
  public function cookieConstant() {
    return [];
  }

  // Positional requirements and options.
  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route('/fixture/positional-csrf', 'fixture.positional_csrf', ['_permission' => 'access content', '_csrf_token' => 'TRUE'], methods: ['POST'])]
  public function positionalCsrf() {
    return [];
  }

  // ruleid: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route('/fixture/positional-cookie', 'fixture.positional_cookie', ['_permission' => 'access content'], ['_auth' => ['cookie']], methods: ['POST'])]
  public function positionalCookie() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route('/fixture/positional-cookie-csrf', 'fixture.positional_cookie_csrf', ['_permission' => 'access content', '_csrf_request_header_token' => 'TRUE'], ['_auth' => ['cookie']], methods: ['POST'])]
  public function positionalCookieCsrf() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/cookie-get', name: 'fixture.cookie_get', methods: ['GET'], requirements: ['_permission' => 'access content'], options: ['_auth' => ['cookie']])]
  public function cookieGet() {
    return [];
  }

}

/**
 * A CSRF requirement on the class attribute applies to every method route.
 */
#[Route(path: '/fixture/protected', requirements: ['_permission' => 'administer fixture', '_csrf_token' => 'TRUE'])]
class ProtectedController extends ControllerBase {

  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'fixture.protected_save', methods: ['POST'])]
  public function save() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/cookie', name: 'fixture.protected_cookie', methods: ['POST'], options: ['_auth' => ['cookie']])]
  public function cookie() {
    return [];
  }

}

/**
 * So does `_auth` on the class attribute, for the companion rule.
 */
#[Route(path: '/api/fixture/keyed', options: ['_auth' => ['key_auth']], requirements: ['_permission' => 'access content'])]
class KeyedController extends ControllerBase {

  // ok: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'fixture.keyed_save', methods: ['PUT'])]
  public function save() {
    return [];
  }

}

/**
 * An invokable controller: its class attribute is the route.
 */
// ruleid: drupal-route-state-changing-without-csrf-attribute
#[Route(path: '/fixture/invoke-post', name: 'fixture.invoke_post', methods: ['POST'], requirements: ['_permission' => 'access content'])]
class InvokablePostController {

  public function __invoke() {
    return [];
  }

}

// ruleid: drupal-route-cookie-auth-state-changing-without-csrf-attribute
#[Route(path: '/fixture/invoke-cookie', name: 'fixture.invoke_cookie', methods: 'DELETE', requirements: ['_permission' => 'access content'], options: ['_auth' => ['cookie']])]
class InvokableCookieController {

  public function __invoke() {
    return [];
  }

}

/**
 * Public routes: drupal-route-public-access-on-admin-path-attribute and
 * drupal-route-public-state-changing-attribute.
 */
class PublicController extends ControllerBase {

  // ruleid: drupal-route-public-access-on-admin-path-attribute
  #[Route(path: '/admin/fixture/report', name: 'fixture.public_admin', requirements: ['_access' => 'TRUE'])]
  public function publicAdmin() {
    return [];
  }

  // ruleid: drupal-route-public-access-on-admin-path-attribute
  #[\Symfony\Component\Routing\Attribute\Route('/admin', 'fixture.public_admin_root', requirements: ['_format' => 'html', '_access' => 'TRUE'])]
  public function publicAdminRoot() {
    return [];
  }

  // ruleid: drupal-route-public-access-on-admin-path-attribute
  #[Route(name: "fixture.public_admin_double", path: "/admin/fixture/double", requirements: ["_access" => "TRUE"])]
  public function publicAdminDouble() {
    return [];
  }

  // ruleid: drupal-route-public-access-on-admin-path-attribute
  #[Route('/admin/fixture/positional', 'fixture.positional_admin', ['_access' => 'TRUE'])]
  public function publicAdminPositional() {
    return [];
  }

  // Symfony adds the leading slash: these are /admin routes too.
  // ruleid: drupal-route-public-access-on-admin-path-attribute
  #[Route(path: 'admin/fixture/no-slash', name: 'fixture.public_admin_no_slash', requirements: ['_access' => 'TRUE'])]
  public function publicAdminNoSlash() {
    return [];
  }

  // ruleid: drupal-route-public-access-on-admin-path-attribute
  #[Route("admin", "fixture.public_admin_no_slash_root", ["_access" => "TRUE"])]
  public function publicAdminNoSlashRoot() {
    return [];
  }

  // ruleid: drupal-route-public-access-on-admin-path-attribute
  #[Route(path: ' //admin/fixture/spaces', name: 'fixture.public_admin_spaces', requirements: ['_access' => 'TRUE'])]
  public function publicAdminSpaces() {
    return [];
  }

  // ok: drupal-route-public-access-on-admin-path-attribute
  #[Route(path: 'administrator/fixture', name: 'fixture.administrator_no_slash', requirements: ['_access' => 'TRUE'])]
  public function notAdminNoSlash() {
    return [];
  }

  // ok: drupal-route-public-access-on-admin-path-attribute
  #[Route(path: '/administrator/fixture', name: 'fixture.administrator', requirements: ['_access' => 'TRUE'])]
  public function notAdmin() {
    return [];
  }

  // ok: drupal-route-public-access-on-admin-path-attribute
  #[Route(path: '/admin/fixture/settings', name: 'fixture.admin_permission', requirements: ['_permission' => 'administer fixture'])]
  public function adminWithPermission() {
    return [];
  }

  // ruleid: drupal-route-public-state-changing-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/api/fixture/import', name: 'fixture.public_post', methods: ['POST'], requirements: ['_access' => 'TRUE'])]
  public function import() {
    return [];
  }

  // ok: drupal-route-public-access-on-admin-path-attribute, drupal-route-public-state-changing-attribute
  #[Route(path: '/fixture/about', name: 'fixture.about', requirements: ['_access' => 'TRUE'])]
  public function about() {
    return [];
  }

  // ruleid: drupal-route-public-state-changing-attribute
  #[Route(path: '/fixture/public-lower', name: 'fixture.public_lower', methods: ['delete'], requirements: ['_access' => 'TRUE', '_csrf_token' => 'TRUE'])]
  public function publicLower() {
    return [];
  }

  // ruleid: drupal-route-public-state-changing-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/fixture/public-scalar', name: 'fixture.public_scalar', methods: 'POST', requirements: ['_access' => 'TRUE'])]
  public function publicScalar() {
    return [];
  }

  // ruleid: drupal-route-public-state-changing-attribute
  #[Route(path: '/fixture/public-const', name: 'fixture.public_const', methods: [Request::METHOD_PUT], requirements: ['_access' => 'TRUE', '_csrf_request_header_token' => 'TRUE'])]
  public function publicConstant() {
    return [];
  }

  // ruleid: drupal-route-public-state-changing-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route('/fixture/public-positional', 'fixture.public_positional', ['_access' => 'TRUE'], methods: ['PATCH'])]
  public function publicPositional() {
    return [];
  }

  // ok: drupal-route-public-state-changing-attribute
  #[Route(path: '/fixture/public-get', name: 'fixture.public_get', methods: ['GET'], requirements: ['_access' => 'TRUE'])]
  public function publicGet() {
    return [];
  }

}

/**
 * On a controller class, `_access` and an /admin path set every method route.
 */
// ruleid: drupal-route-public-access-on-admin-path-attribute
#[Route(path: '/admin/fixture/open', requirements: ['_access' => 'TRUE'])]
class PublicAdminController extends ControllerBase {

  // ok: drupal-route-without-access-check-attribute
  #[Route(path: '/page', name: 'fixture.public_admin_page')]
  public function page() {
    return [];
  }

}

/**
 * Other attributes are not routes.
 */
class FixtureHooks {

  // ok: drupal-route-without-access-check-attribute
  #[\Drupal\Core\Hook\Attribute\Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, $form_id) {}

}

/**
 * A class `_auth` that accepts the session cookie does not suppress the CSRF finding.
 */
#[Route(path: '/fixture/class-cookie', options: ['_auth' => ['key_auth', 'cookie']], requirements: ['_permission' => 'access content'])]
class ClassCookieController extends ControllerBase {

  // ruleid: drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'fixture.class_cookie_save', methods: ['POST'])]
  public function save() {
    return [];
  }

}

/**
 * On a form class every attribute is its own route: one does not cover the next.
 */
// ok: drupal-route-without-access-check-attribute
#[Route(path: '/fixture/form-a', name: 'fixture.form_a', requirements: ['_permission' => 'access content'])]
// ruleid: drupal-route-without-access-check-attribute
#[Route(path: '/fixture/form-b', name: 'fixture.form_b')]
class TwoRoutesForm extends ConfigFormBase {

  public function getFormId() {
    return 'fixture_two_routes';
  }

}

// ok: drupal-route-state-changing-without-csrf-attribute
#[Route(path: '/fixture/invoke-a', name: 'fixture.invoke_a', methods: ['POST'], requirements: ['_permission' => 'access content', '_csrf_token' => 'TRUE'])]
// ruleid: drupal-route-state-changing-without-csrf-attribute
#[Route(path: '/fixture/invoke-b', name: 'fixture.invoke_b', methods: ['POST'], requirements: ['_permission' => 'access content'])]
// ruleid: drupal-route-cookie-auth-state-changing-without-csrf-attribute
#[Route(path: '/fixture/invoke-c', name: 'fixture.invoke_c', methods: ['POST'], requirements: ['_permission' => 'access content'], options: ['_auth' => ['cookie']])]
class TwoRoutesInvokable {

  public function __invoke() {
    return [];
  }

}

/**
 * Positional requirements on the class attribute.
 */
#[\Symfony\Component\Routing\Attribute\Route('/fixture/class-positional', 'fixture.class_positional.', ['_permission' => 'access content', '_csrf_token' => 'TRUE'])]
class ClassPositionalController extends ControllerBase {

  // ok: drupal-route-without-access-check-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'save', methods: ['POST'])]
  public function save() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/cookie', name: 'cookie', methods: ['POST'], options: ['_auth' => ['cookie']])]
  public function cookie() {
    return [];
  }

}

/**
 * Positional options on the class attribute.
 */
#[\Symfony\Component\Routing\Attribute\Route('/fixture/class-positional-auth', null, [], ['parameters' => ['node' => ['type' => 'entity:node']], '_auth' => ['key_auth']])]
class ClassPositionalAuthController extends ControllerBase {

  // The class options hold `_auth` and no access requirement.
  // ruleid: drupal-route-without-access-check-attribute
  #[Route(path: '/save', name: 'fixture.positional_auth', methods: ['POST'])]
  public function save() {
    // ok: drupal-route-state-changing-without-csrf-attribute
    return [];
  }

}

/**
 * Earlier entries of the class arrays hold brackets, semicolons and `)]`.
 */
#[Route(path: '/fixture/brackets', requirements: ['id' => '[0-9]+', 'sep' => '[;)\]]', 'x' => ')]', '_permission' => 'access content', '_csrf_token' => 'TRUE', 'y' => '[^;]+'])]
class BracketRequirementsController extends ControllerBase {

  // ok: drupal-route-without-access-check-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'fixture.brackets_save', methods: ['POST'])]
  public function save() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/cookie', name: 'fixture.brackets_cookie', methods: ['POST'], options: ['_auth' => ['cookie']])]
  public function cookie() {
    return [];
  }

}

/**
 * Skipping brackets and strings does not find keys where there are none.
 */
#[Route(path: '/fixture/brackets-open', requirements: ['id' => '[0-9]+', 'x' => "'_permission' => ', _csrf_token"], defaults: ['_permission' => 'x'])]
class BracketOpenController extends ControllerBase {

  // ruleid: drupal-route-without-access-check-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'fixture.brackets_open', methods: ['POST'])]
  public function save() {
    return [];
  }

  // ruleid: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/cookie', name: 'fixture.brackets_open_cookie', methods: ['POST'], requirements: ['_permission' => 'x'], options: ['_auth' => ['cookie']])]
  public function cookie() {
    return [];
  }

}

/**
 * The class attribute first in a group, before another attribute.
 */
#[Route(path: '/fixture/group-first', requirements: ['_permission' => 'access content', '_csrf_token' => 'TRUE']), \Deprecated]
class GroupFirstController extends ControllerBase {

  // ok: drupal-route-without-access-check-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'fixture.group_first_save', methods: ['POST'])]
  public function save() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/cookie', name: 'fixture.group_first_cookie', methods: ['POST'], options: ['_auth' => ['cookie']])]
  public function cookie() {
    return [];
  }

}

/**
 * A trailing comma in the attribute group.
 */
#[Route(path: '/fixture/group-comma', requirements: ['_permission' => 'access content', '_csrf_token' => 'TRUE']),]
class GroupCommaController extends ControllerBase {

  // ok: drupal-route-without-access-check-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'fixture.group_comma_save', methods: ['POST'])]
  public function save() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/cookie', name: 'fixture.group_comma_cookie', methods: ['POST'], options: ['_auth' => ['cookie']])]
  public function cookie() {
    return [];
  }

}

/**
 * Comments, a docblock and other attributes around the class attribute.
 */
#[\AllowDynamicProperties, Route(path: '/fixture/commented', requirements: [
  // A comment with a ] in it, and an apostrophe's.
  '_permission' => 'access content',
  '_csrf_token' => 'TRUE',
])]
// A line comment.
# A hash comment.
/**
 * A docblock with a ] and a ).
 */
#[\Deprecated('Use [another] one.')]
/* A block comment. */
final class CommentedController extends ControllerBase {

  // ok: drupal-route-without-access-check-attribute, drupal-route-state-changing-without-csrf-attribute
  #[Route(path: '/save', name: 'fixture.commented_save', methods: ['POST'])]
  public function save() {
    return [];
  }

  // ok: drupal-route-cookie-auth-state-changing-without-csrf-attribute
  #[Route(path: '/cookie', name: 'fixture.commented_cookie', methods: ['POST'], options: ['_auth' => ['cookie']])]
  public function cookie() {
    return [];
  }

}
