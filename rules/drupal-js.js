// Fixtures for rules/drupal-js.yml.
// An annotation marks the line below: `ruleid` must be reported by the rule, `ok` must not.
//   semgrep --test rules/
// These are deliberately unsafe examples used only as test input for the rules; they are
// never loaded by Drupal. They are written as behaviors, the way theme and module code is.

(function ($, Drupal, drupalSettings, once) {
  // --- drupal-js-dom-xss-from-url -------------------------------------------------------

  Drupal.behaviors.exampleUrl = {
    attach(context) {
      once('example-url', '.example-url', context).forEach((element) => {
        const hash = window.location.hash.substring(1);
        // ruleid: drupal-js-dom-xss-from-url
        element.innerHTML = decodeURIComponent(hash);
        const query = new URLSearchParams(window.location.search);
        const term = query.get('search');
        // ruleid: drupal-js-dom-xss-from-url
        element.innerHTML += `<p>Results for ${term}</p>`;
        // ruleid: drupal-js-dom-xss-from-url
        element.insertAdjacentHTML('beforeend', '<a href="' + document.location.href + '">x</a>');
        // ruleid: drupal-js-dom-xss-from-url
        $(element).find('.title').html(term);
        // ruleid: drupal-js-dom-xss-from-url
        $(element).append('<span>' + document.referrer + '</span>');
        // ruleid: drupal-js-dom-xss-from-url
        $('<div class="term">' + term + '</div>').appendTo(element);
        // ruleid: drupal-js-dom-xss-from-url
        document.write(location.search);
        // ruleid: drupal-js-dom-xss-from-url
        Drupal.announce(Drupal.t('Searching for !term', { '!term': term }));
        // ruleid: drupal-js-dom-xss-from-url
        element.outerHTML = window.name;
        // ruleid: drupal-js-dom-xss-from-url
        $(element).append($.trim(location.hash));
        // ok: drupal-js-dom-xss-from-url
        $(element)[0].append(term);
        // ok: drupal-js-dom-xss-from-url
        $(element).get(0).append(term);
        // Placeholders kept in a variable cannot be checked for `!` keys.
        const args = { '!term': term };
        // ruleid: drupal-js-dom-xss-from-url
        element.innerHTML = Drupal.t('Results for !term', args);
        const messages = new Drupal.Message();
        // ruleid: drupal-js-dom-xss-from-url
        messages.add(term);

        // ok: drupal-js-dom-xss-from-url
        element.textContent = term;
        // ok: drupal-js-dom-xss-from-url
        $(element).find('.title').text(term);
        // ok: drupal-js-dom-xss-from-url
        element.innerHTML = Drupal.checkPlain(term);
        // ok: drupal-js-dom-xss-from-url
        element.innerHTML = `<p>${Drupal.t('Results for @term', { '@term': term })}</p>`;
        // ok: drupal-js-dom-xss-from-url
        Drupal.announce(Drupal.t('Searching for %term', { '%term': term }));
        // ok: drupal-js-dom-xss-from-url
        $(element).html($('<div>').text(term).html());
        // ok: drupal-js-dom-xss-from-url
        element.innerHTML = '<a href="?page=' + encodeURIComponent(term) + '">next</a>';
        // ok: drupal-js-dom-xss-from-url
        element.innerHTML = '<span>' + parseInt(query.get('page'), 10) + '</span>';
        // ok: drupal-js-dom-xss-from-url
        element.append(term);
        // ok: drupal-js-dom-xss-from-url
        $(location.hash).addClass('is-active');
        // ok: drupal-js-dom-xss-from-url
        $(hash).addClass('is-active');
        // ok: drupal-js-dom-xss-from-url
        $('#' + term).addClass('is-active');
        // ok: drupal-js-dom-xss-from-url
        $(`.facet-${term}`).addClass('is-active');
        const data = new FormData();
        // ok: drupal-js-dom-xss-from-url
        data.append('search', term);
        // ok: drupal-js-dom-xss-from-url
        element.classList.add(term);
      });
    },
  };

  // A message handler that never checks where the message came from.
  window.addEventListener('message', (event) => {
    // ruleid: drupal-js-dom-xss-from-url
    document.querySelector('.preview').innerHTML = event.data.html;
  });

  // The same handler with an origin check is not reported.
  window.addEventListener('message', (event) => {
    if (event.origin !== window.location.origin) {
      return;
    }
    // ok: drupal-js-dom-xss-from-url
    document.querySelector('.preview').innerHTML = event.data.html;
  });

  // A WebSocket message is not a cross-window message.
  const socket = new WebSocket('wss://example.com/feed');
  socket.onmessage = (event) => {
    // ok: drupal-js-dom-xss-from-url
    document.querySelector('.feed').innerHTML = event.data;
  };

  // jQuery's event.data is handler data, not a message.
  $(document).on('click', '.toggle', { label: 'x' }, (event) => {
    // ok: drupal-js-dom-xss-from-url
    $(event.target).html(event.data.label);
  });

  // --- drupal-js-dom-xss-from-settings --------------------------------------------------

  Drupal.behaviors.exampleSettings = {
    attach: function (context, settings) {
      const config = settings.exampleSettings;
      once('example-settings', '.example-settings', context).forEach((element) => {
        // ruleid: drupal-js-dom-xss-from-settings
        element.innerHTML = '<h2>' + config.title + '</h2>';
        // ruleid: drupal-js-dom-xss-from-settings
        $(element).prepend(`<p class="intro">${config.intro}</p>`);
        // ruleid: drupal-js-dom-xss-from-settings, drupal-js-translation-string-not-literal
        $(element).find('.label').replaceWith(Drupal.t(config.label));
        const template = config.template;
        // ruleid: drupal-js-dom-xss-from-settings
        $(element).after(template);
        // ok: drupal-js-dom-xss-from-settings
        $(template).hide();
        const $intro = $('<p class="intro"></p>').text(config.intro);
        // ok: drupal-js-dom-xss-from-settings
        $(element).append($intro);
        // ok: drupal-js-dom-xss-from-settings
        $(element).find(config.selector).addClass('is-active');
        // ok: drupal-js-dom-xss-from-settings
        $(config.selector).addClass('is-active');
        // ok: drupal-js-dom-xss-from-settings
        $(once('example-settings-items', config.selector, context)).addClass('is-ready');
        const option = document.createElement('option');
        option.value = config.id;
        option.textContent = config.title;
        // ok: drupal-js-dom-xss-from-settings
        $(element).find('select').append(option);
        // ok: drupal-js-dom-xss-from-settings
        element.querySelector('h2').textContent = config.title;
        // ok: drupal-js-dom-xss-from-settings
        element.innerHTML = Drupal.t('@count items', { '@count': config.count });
        // ok: drupal-js-dom-xss-from-settings
        element.innerHTML = Drupal.formatPlural(config.count, '1 item', '@count items');
        // ok: drupal-js-dom-xss-from-settings
        $(`#${config.id}`).show();
        const isOpen = config.state === 'open';
        // ok: drupal-js-dom-xss-from-settings
        element.innerHTML = `<span data-open="${isOpen}"></span>`;
      });
    },
  };

  Drupal.behaviors.exampleGlobalSettings = {
    attach(context) {
      const options = drupalSettings.exampleGlobal;
      // ruleid: drupal-js-dom-xss-from-settings
      $(context).find('.summary').html(options.summary);
      // ruleid: drupal-js-dom-xss-from-settings
      document.querySelector('.name').innerHTML = window.drupalSettings.user.name;
      // ok: drupal-js-dom-xss-from-settings
      $(context).find('.summary').text(options.summary);
    },
  };

  Drupal.behaviors.exampleAjax = {
    attach(context) {
      const target = context.querySelector('.results');
      $.ajax({
        url: '/example/search',
        dataType: 'json',
        success(response) {
          // ruleid: drupal-js-dom-xss-from-settings
          target.innerHTML = response.items.join('');
        },
      });
      $.getJSON('/example/count', function (response) {
        // ruleid: drupal-js-dom-xss-from-settings
        $(target).append('<li>' + response.label + '</li>');
        // ok: drupal-js-dom-xss-from-settings
        $(target).find('.count').text(response.label);
      });
      $.ajax('/example/label').then(function (response) {
        // ruleid: drupal-js-dom-xss-from-settings
        target.innerHTML = response.label;
      });
      fetch('/example/items')
        .then((reply) => reply.json())
        .then((items) => {
          // ruleid: drupal-js-dom-xss-from-settings
          target.innerHTML = items[0].title;
        });
    },
  };

  async function loadSummary(target) {
    const reply = await fetch('/example/summary');
    const text = await reply.text();
    // ruleid: drupal-js-dom-xss-from-settings
    target.insertAdjacentHTML('afterbegin', text);
  }

  async function loadTitle(target) {
    const data = await $.getJSON('/example/title');
    // ruleid: drupal-js-dom-xss-from-settings
    target.innerHTML = data.title;
  }

  // --- drupal-js-eval -------------------------------------------------------------------

  function runLater(name, settings) {
    // ruleid: drupal-js-eval
    eval(settings.callback);
    // ruleid: drupal-js-eval
    const fn = new Function('value', settings.body);
    // ruleid: drupal-js-eval
    setTimeout('Drupal.example.' + name + '()', 100);
    // ruleid: drupal-js-eval
    window.setInterval(`refresh("${name}")`, 1000);
    // ok: drupal-js-eval
    setTimeout(() => Drupal.example[name](), 100);
    // ok: drupal-js-eval
    setTimeout(fn, 100);
    // ok: drupal-js-eval
    window.setTimeout(Drupal.example.refresh, 1000);
    // ok: drupal-js-eval
    const parsed = JSON.parse(settings.json);
    return parsed;
  }

  // --- drupal-js-translation-string-not-literal -----------------------------------------

  function labels(settings, count) {
    // ruleid: drupal-js-translation-string-not-literal
    const a = Drupal.t(settings.label);
    // ruleid: drupal-js-translation-string-not-literal
    const b = Drupal.t('Hello ' + settings.name);
    // ruleid: drupal-js-translation-string-not-literal
    const c = Drupal.t(`Hello ${settings.name}`);
    // ruleid: drupal-js-translation-string-not-literal
    const d = Drupal.formatPlural(count, settings.one, '@count items');
    // ok: drupal-js-translation-string-not-literal
    const e = Drupal.t('Hello @name', { '@name': settings.name });
    // ok: drupal-js-translation-string-not-literal
    const f = Drupal.t('Close', {}, { context: 'Dialog' });
    // ok: drupal-js-translation-string-not-literal
    const g = Drupal.formatPlural(count, '1 item', '@count items');
    return [a, b, c, d, e, f, g];
  }
})(jQuery, Drupal, drupalSettings, once);

// The path of the URL is input too.
function fromPath(box) {
  // ruleid: drupal-js-dom-xss-from-url
  box.innerHTML = decodeURIComponent(location.pathname);
}
