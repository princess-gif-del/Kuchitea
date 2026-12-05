/* Ku Chí Tea — shared front-end scripts */

(function () {
    // Respect reduced-motion settings
    if (
        window.matchMedia &&
        matchMedia('(prefers-reduced-motion: reduce)').matches
    ) {
        var c = document.querySelector('#heroCarousel');

        if (c && window.bootstrap) {
            bootstrap.Carousel.getOrCreateInstance(c, {
                ride: false,
                interval: false
            }).pause();
        }
    }

    // Branch finder: highlight the closest branch
    var btn = document.getElementById('locateBtn');

    if (btn) {
        var out = document.getElementById('locateMsg');
        var grid = document.getElementById('branchGrid');

        // Calculate distance between two locations
        var km = function (a, b, c, d) {
            var r = Math.PI / 180;
            var x = (c - a) * r;
            var y = (d - b) * r;

            var h =
                Math.sin(x / 2) ** 2 +
                Math.cos(a * r) *
                Math.cos(c * r) *
                Math.sin(y / 2) ** 2;

            return 12742 * Math.asin(Math.sqrt(h));
        };

        // Get visitor location
        btn.addEventListener('click', function () {
            if (!navigator.geolocation) {
                out.textContent = 'Your browser can’t share its location. Pick a branch from the list.';
                return;
            }

            btn.disabled = true;
            out.textContent = 'Finding your location…';

            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    // Calculate distance for each branch
                    var cols = [].slice.call(grid.querySelectorAll('[data-lat]'));

                    cols.forEach(function (col) {
                        col._d = km(
                            pos.coords.latitude,
                            pos.coords.longitude,
                            +col.dataset.lat,
                            +col.dataset.lng
                        );

                        col.querySelector('.dist').textContent =
                            col._d.toFixed(1) + ' km away';

                        col.querySelector('.bcard').classList.remove('nearest');

                        var tag = col.querySelector('.near-tag');

                        if (tag) {
                            tag.remove();
                        }
                    });

                    // Sort branches from nearest to farthest
                    cols.sort(function (a, b) {
                        return a._d - b._d;
                    }).forEach(function (col) {
                        grid.appendChild(col);
                    });

                    // Highlight the closest branch
                    var first = cols[0];

                    first.querySelector('.bcard').classList.add('nearest');

                    first.querySelector('h3').insertAdjacentHTML(
                        'afterend',
                        '<span class="badge near-tag" style="background:var(--leaf);color:#1d2610;width:fit-content">Closest to you</span>'
                    );

                    // Display closest branch information
                    out.innerHTML =
                        '<i class="bi bi-geo-alt-fill text-leaf"></i> Closest branch: <b>' +
                        first.querySelector('h3').textContent +
                        '</b> (' +
                        first._d.toFixed(1) +
                        ' km)';

                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Update my location';
                },
                function () {
                    // Handle location errors
                    out.textContent = 'We couldn’t get your location. Allow location access in your browser, or pick a branch below.';
                    btn.disabled = false;
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000
                }
            );
        });
    }
})();

/* Cart stored in the browser, one cart per branch */

// Shopping cart functions
var KC = {
    key: function (b) {
        return 'kc_cart_' + b;
    },

    get: function (b) {
        try {
            return JSON.parse(localStorage.getItem(KC.key(b))) || [];
        } catch (e) {
            return [];
        }
    },

    set: function (b, items) {
        localStorage.setItem(KC.key(b), JSON.stringify(items));
    },

    clear: function (b) {
        localStorage.removeItem(KC.key(b));
    },

    // Orders placed or looked up on this device (so a customer can come back without an account)
    orders: function () {
        try {
            return JSON.parse(localStorage.getItem('kc_orders')) || [];
        } catch (e) {
            return [];
        }
    },

    saveOrder: function (o) {
        try {
            var list = KC.orders().filter(function (x) {
                return x.code !== o.code;
            });

            list.unshift(o);
            localStorage.setItem('kc_orders', JSON.stringify(list.slice(0, 10)));
        } catch (e) {}
    },

    // Format amount in Philippine pesos
    peso: function (n) {
        return '₱' + Number(n).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }
};
