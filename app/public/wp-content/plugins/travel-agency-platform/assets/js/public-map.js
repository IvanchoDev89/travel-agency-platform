(function() {
  function tapMapEsc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

jQuery(function($) {
  var tapMap = {
    map: null,
    cluster: null,
    markers: [],
    lastBounds: [],
    previousView: 'grid',

    init: function() {
      var self = this;
      var $toggle = $('.tap-view-btn[data-view="map"]');
      if (!$toggle.length || !$('#tap-map').length) return;

      $toggle.on('click', function() {
        self.withLeaflet(function() { self.setView('map'); });
      });

      // Also allow closing from the panel header, not only from inside the map.
      $('#tap-map-wrap').on('click', '.tap-map-close', function() {
        self.setView(self.previousView === 'list' ? 'list' : 'grid');
      });
    },

    leafletLoading: false,
    leafletQueue: [],

    /** Load Leaflet + MarkerCluster once, only when the map is opened. */
    withLeaflet: function(cb) {
      if (window.L && window.L.markerClusterGroup) { cb(); return; }
      this.leafletQueue.push(cb);
      if (this.leafletLoading) return;
      this.leafletLoading = true;
      var self = this;
      var base = (window.tapMapData && tapMapData.pluginUrl) || '';
      ['leaflet/leaflet.css', 'leaflet/leaflet.markercluster.css', 'leaflet/leaflet.markercluster.default.css'].forEach(function(href) {
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = base + 'assets/' + href;
        document.head.appendChild(link);
      });
      var scripts = ['leaflet/leaflet.js', 'leaflet/leaflet.markercluster.js'];
      var i = 0;
      var next = function() {
        if (i >= scripts.length) {
          self.leafletLoading = false;
          var queue = self.leafletQueue.slice();
          self.leafletQueue = [];
          queue.forEach(function(fn) { try { fn(); } catch (e) {} });
          return;
        }
        var script = document.createElement('script');
        script.src = base + 'assets/' + scripts[i++];
        script.onload = next;
        script.onerror = function() { self.leafletLoading = false; self.leafletQueue = []; };
        document.body.appendChild(script);
      };
      next();
    },

    setView: function(view) {
      if (view === 'map') {
        var self = this;
        // Remember whether the visitor was on grid or list, so closing the
        // map restores the same layout instead of always going back to grid.
        if (!$('#tap-map-wrap').is(':visible')) {
          this.previousView = $('input[name="view"]').val() === 'list' ? 'list' : 'grid';
        }
        $('.tap-view-btn').removeClass('active').attr('aria-pressed', 'false');
        $('.tap-view-btn[data-view="map"]').addClass('active').attr('aria-pressed', 'true');
        $('#tap-map-wrap').show();
        $('.tap-listing-archive-grid').hide();
        this.render();
        // The map container was hidden when Leaflet initialized, so tell it
        // to recalculate its size once it is visible.
        window.setTimeout(function() {
          if (!self.map) return;
          self.map.invalidateSize();
          if (self.lastBounds && self.lastBounds.length) {
            self.map.fitBounds(self.lastBounds, { padding: [30, 30], maxZoom: 14 });
          }
        }, 80);
        // Map is a transient view; don't persist it to the filter form
        $('input[name="view"]').val('grid');
      } else {
        $('.tap-view-btn').removeClass('active').attr('aria-pressed', 'false');
        $('.tap-view-btn[data-view="' + view + '"]').addClass('active').attr('aria-pressed', 'true');
        $('input[name="view"]').val(view);
        $('.tap-listing-archive-grid').toggleClass('tap-archive-list', view === 'list');
        $('#tap-map-wrap').hide();
        $('.tap-listing-archive-grid').show();
      }
    },

    getData: function() {
      var el = document.getElementById('tap-map-data');
      if (!el || !el.value) return [];
      try { return JSON.parse(el.value); } catch (e) { return []; }
    },

    render: function() {
      var self = this;
      var items = this.getData();
      var hasCoords = items.some(function(i) { return i.lat && i.lng; });
      // Costa Rica fallback; archives are country-scoped.
      var center = [9.7489, -83.7534];

      if (!this.map) {
        this.map = L.map('tap-map').setView(center, hasCoords ? 7 : 6);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          attribution: '&copy; OpenStreetMap contributors'
        }).addTo(this.map);

        this.cluster = L.markerClusterGroup({
          maxClusterRadius: 40,
          showCoverageOnHover: false,
          spiderfyOnMaxZoom: true
        });
        this.map.addLayer(this.cluster);

        // Leaflet prepends its detected imagePath to these file names. Keep
        // them relative and point imagePath at our bundled assets, otherwise
        // absolute URLs get prefixed twice and the pins fail to load.
        L.Icon.Default.imagePath = tapMapData.pluginUrl + 'assets/leaflet/';
        L.Icon.Default.mergeOptions({
          iconUrl: 'marker-icon.png',
          iconRetinaUrl: 'marker-icon-2x.png',
          shadowUrl: 'marker-shadow.png'
        });
      } else {
        this.cluster.clearLayers();
        this.markers = [];
      }

      var hasAny = false;
      var bounds = [];
      $.each(items, function(i, item) {
        var lat = parseFloat(item.lat);
        var lng = parseFloat(item.lng);
        if (isNaN(lat) || isNaN(lng)) return;
        hasAny = true;
        bounds.push([lat, lng]);

        var marker = L.marker([lat, lng]);
        var placeholder = item.type === 'tap_tour' ? '🗺️' : (item.type === 'tap_accommodation' ? '🏨' : '📍');
        var priceHtml = '';
        if (item.price) {
          priceHtml = '<span class="tap-map-popup-price">$' + tapMapEsc(item.price) +
            ' <small>' + tapMapEsc(item.price_suffix || '/ noche') + '</small></span>';
        }
        var popup =
          '<div class="tap-map-popup">' +
            (item.img ? '<img class="tap-map-popup-img" src="' + tapMapEsc(item.img) + '" alt="" loading="lazy" decoding="async">' : '<div class="tap-map-popup-img-placeholder">' + placeholder + '</div>') +
            '<div class="tap-map-popup-info">' +
              '<a class="tap-map-popup-title" href="' + tapMapEsc(item.url) + '">' + tapMapEsc(item.title) + '</a>' +
              (item.city ? '<span class="tap-map-popup-city">' + tapMapEsc(item.city) + '</span>' : '') +
              priceHtml +
              '<a class="tap-map-popup-cta" href="' + tapMapEsc(item.url) + '">Ver</a>' +
            '</div>' +
          '</div>';
        marker.bindPopup(popup, { minWidth: 220 });
        self.cluster.addLayer(marker);
      });

      this.lastBounds = bounds;
      if (hasAny && bounds.length) {
        this.map.fitBounds(bounds, { padding: [30, 30], maxZoom: 14 });
      } else {
        this.map.setView(center, 6);
      }
    }
  };

  tapMap.init();
});
})();
