/* global Drupal */
(function (Drupal) {
  'use strict';
  // noinspection JSUnusedGlobalSymbols
  Drupal.behaviors.nlpCountyFilter = {
    attach: function (context) {
      context.querySelectorAll('.nlp-county-select').forEach(function (el) {
        if (el.dataset.nlpCountyFilterAttached) { return; }
        el.dataset.nlpCountyFilterAttached = 'true';
        el.addEventListener('change', function () {
          var url = new URL(window.location.href);
          url.searchParams.set('county_index', el.value);
          url.searchParams.set('pct_index', '0');
          window.location.href = url.toString();
        });
      });
    }
  };
}(Drupal));
