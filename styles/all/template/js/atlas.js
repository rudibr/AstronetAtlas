/**
 * Astronet Atlas – himmelkort med Aladin Lite v3
 * @license GNU General Public License, version 2 (GPL-2.0)
 */
(function () {
	'use strict';

	var root = document.getElementById('atlas-sky');
	if (!root) {
		return;
	}

	var cfg = root.dataset;
	var i18n = {};
	try {
		i18n = JSON.parse(document.getElementById('atlas-i18n').textContent);
	} catch (e) { /* ignoreres */ }

	var LAT = parseFloat(cfg.lat) || 56.0;
	var LON = parseFloat(cfg.lon) || 10.5;
	var RAD = Math.PI / 180;
	var COLOR_IMG = '#f6b26b';
	var COLOR_FOCUS = '#ffe066';
	var COLOR_OBJ = '#9fc5e8';
	var aladin = null;
	var byId = {};
	var images = [];
	var start = null;          // startvisning, som "Nulstil" går tilbage til
	var overlayNames = [];     // billeder lagt på himlen, som "Nulstil" fjerner
	var popup = null;

	// -------------------------------------------------------------- hjælpere

	function t(key) {
		return i18n[key] || key;
	}

	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(str).replace(/%(\d+\$)?[sd]/g, function () { return args[i++]; });
	}

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function objectUrl(slug) {
		return cfg.objectUrl.replace('slugx', encodeURIComponent(slug));
	}

	/** Lokal stjernetid i grader for Astronets position */
	function lst(date) {
		var d = date.getTime() / 86400000 + 2440587.5 - 2451545.0;
		return (((280.46061837 + 360.98564736629 * d + LON) % 360) + 360) % 360;
	}

	/** Højde over horisonten i grader */
	function altitude(ra, dec, date) {
		var ha = (lst(date) - ra) * RAD;
		var p = LAT * RAD;
		var d = dec * RAD;
		return Math.asin(Math.sin(p) * Math.sin(d) + Math.cos(p) * Math.cos(d) * Math.cos(ha)) / RAD;
	}

	/** "I aften" = kl. 23 i dag, eller nu hvis klokken er efter midnat */
	function tonight() {
		var now = new Date();
		if (now.getHours() < 6) {
			return now;
		}
		var d = new Date(now);
		d.setHours(23, 0, 0, 0);
		return d;
	}

	// -------------------------------------------------------------- sidekolonne

	function listItem(o, extra) {
		var li = document.createElement('li');
		var a = document.createElement('a');
		a.href = objectUrl(o.slug);
		a.textContent = o.name;
		li.appendChild(a);
		var small = document.createElement('span');
		small.className = 'atlas-muted';
		small.textContent = ' ' + extra;
		li.appendChild(small);
		return li;
	}

	function buildSidebar(data) {
		var stats = document.getElementById('atlas-stats');
		if (stats) {
			var users = {};
			data.images.forEach(function (img) { users[img.uid] = true; });
			stats.textContent = fmt(t('STATS_JS'), data.images.length, data.objects.length, Object.keys(users).length);
		}

		var when = tonight();
		var tonightEl = document.getElementById('atlas-tonight');
		if (tonightEl) {
			var up = data.objects
				.map(function (o) { return { o: o, alt: altitude(o.ra, o.dec, when) }; })
				.filter(function (x) { return x.alt >= 25; })
				.sort(function (a, b) { return (b.o.n - a.o.n) || (b.alt - a.alt); })
				.slice(0, 8);
			if (!up.length) {
				tonightEl.innerHTML = '<li class="atlas-muted">' + esc(t('NONE_TONIGHT')) + '</li>';
			}
			up.forEach(function (x) {
				tonightEl.appendChild(listItem(x.o, fmt(t('TONIGHT_ALT'), Math.round(x.alt), x.o.n)));
			});
		}

		var topEl = document.getElementById('atlas-top');
		if (topEl) {
			data.objects.slice()
				.sort(function (a, b) { return b.n - a.n; })
				.slice(0, 8)
				.forEach(function (o) { topEl.appendChild(listItem(o, fmt(t('IMAGES_SHORT'), o.n))); });
		}

		// Objektsiden: højde i aften for objektet
		var altEl = document.getElementById('atlas-alt');
		if (altEl && cfg.focusRa) {
			altEl.textContent = fmt(t('ALTITUDE'), Math.round(altitude(parseFloat(cfg.focusRa), parseFloat(cfg.focusDec), when)));
		}
	}

	// -------------------------------------------------------------- kortet

	function popupHtml(img) {
		var html = '<div class="atlas-popup">';
		html += '<a href="' + esc(img.topic) + '"><img src="' + esc(img.thumb) + '" alt="" loading="lazy"></a>';
		html += '<div class="atlas-popup-meta">' + esc(t('BY')) + ' <strong>' + esc(img.user) + '</strong> · ' + esc(img.date) + '</div>';
		html += '<div class="atlas-popup-meta">' + esc(img.fov) + '</div>';
		html += '<div class="atlas-popup-links"><a href="' + esc(img.topic) + '">' + esc(t('THREAD')) + '</a>';
		if (img.mainSlug) {
			html += ' · <a href="' + esc(objectUrl(img.mainSlug)) + '">' + esc(img.main) + '</a>';
		}
		html += ' · <a href="#" class="atlas-show-on-sky" data-id="' + img.id + '">' + esc(t('SHOW_ON_SKY')) + '</a></div>';
		return html + '</div>';
	}

	/**
	 * Himmelkoordinat -> pixel (1-baseret, rækker fra toppen som solve-field) med TAN-projektion.
	 * Returnerer null, hvis punktet er på den anden side af himlen.
	 */
	function world2pix(w, ra, dec) {
		var ra0 = w.CRVAL1 * RAD, dec0 = w.CRVAL2 * RAD;
		var a = ra * RAD, d = dec * RAD, dra = a - ra0;
		var cosc = Math.sin(dec0) * Math.sin(d) + Math.cos(dec0) * Math.cos(d) * Math.cos(dra);
		if (cosc <= 0) {
			return null;
		}
		var xi = Math.cos(d) * Math.sin(dra) / cosc / RAD;
		var eta = (Math.cos(dec0) * Math.sin(d) - Math.sin(dec0) * Math.cos(d) * Math.cos(dra)) / cosc / RAD;
		var det = w.CD1_1 * w.CD2_2 - w.CD1_2 * w.CD2_1;
		return [
			w.CRPIX1 + (w.CD2_2 * xi - w.CD1_2 * eta) / det,
			w.CRPIX2 + (-w.CD2_1 * xi + w.CD1_1 * eta) / det
		];
	}

	/** Pixel (1-baseret) -> himmelkoordinat med TAN-projektion */
	function pix2world(w, x, y) {
		var dx = x - w.CRPIX1, dy = y - w.CRPIX2;
		var xi = (w.CD1_1 * dx + w.CD1_2 * dy) * RAD;
		var eta = (w.CD2_1 * dx + w.CD2_2 * dy) * RAD;
		var ra0 = w.CRVAL1 * RAD, dec0 = w.CRVAL2 * RAD;
		var rho = Math.sqrt(xi * xi + eta * eta);
		if (rho === 0) {
			return [w.CRVAL1, w.CRVAL2];
		}
		var c = Math.atan(rho);
		var dec = Math.asin(Math.cos(c) * Math.sin(dec0) + eta * Math.sin(c) * Math.cos(dec0) / rho);
		var ra = ra0 + Math.atan2(xi * Math.sin(c), rho * Math.cos(dec0) * Math.cos(c) - eta * Math.sin(dec0) * Math.sin(c));
		return [((ra / RAD) % 360 + 360) % 360, dec / RAD];
	}

	/** Billedets kant til heat-laget: hjørnerne, eller flere punkter for store felter, så kanten bliver buet */
	function heatOutline(img) {
		var w = img.w;
		if (!w || img.r < 4) {
			return img.c;
		}
		var X = w.NAXIS1 + 0.5, Y = w.NAXIS2 + 0.5, N = 6, pts = [], i;
		for (i = 0; i < N; i++) { pts.push(pix2world(w, 0.5 + (X - 0.5) * i / N, 0.5)); }
		for (i = 0; i < N; i++) { pts.push(pix2world(w, X, 0.5 + (Y - 0.5) * i / N)); }
		for (i = 0; i < N; i++) { pts.push(pix2world(w, X - (X - 0.5) * i / N, Y)); }
		for (i = 0; i < N; i++) { pts.push(pix2world(w, 0.5, Y - (Y - 0.5) * i / N)); }
		return pts;
	}

	// -------------------------------------------------------------- heat-lag

	var HEAT_KEY = 'astronetAtlasHeatLayer';
	var heatLayer = null;

	function heatWanted() {
		try {
			return window.localStorage.getItem(HEAT_KEY) !== 'off';
		} catch (e) {
			return true;
		}
	}

	function setHeat(on) {
		if (heatLayer) {
			if (on) { heatLayer.show(); } else { heatLayer.hide(); }
		}
		var btn = document.getElementById('atlas-heat-toggle');
		if (btn) {
			btn.setAttribute('aria-pressed', on ? 'true' : 'false');
		}
		try {
			window.localStorage.setItem(HEAT_KEY, on ? 'on' : 'off');
		} catch (e) { /* fx privat tilstand: ignoreres */ }
	}

	/** Alle billeder, hvis felt indeholder punktet. Mindste felt (mest detaljerede) først. */
	function imagesAt(ra, dec) {
		return images.filter(function (img) {
			if (!img.w || separation(ra, dec, img.ra, img.dec) > img.r * 1.05) {
				return false;
			}
			var p = world2pix(img.w, ra, dec);
			return p && p[0] >= 0.5 && p[0] <= img.w.NAXIS1 + 0.5 && p[1] >= 0.5 && p[1] <= img.w.NAXIS2 + 0.5;
		}).sort(function (a, b) { return a.r - b.r; });
	}

	function separation(ra1, dec1, ra2, dec2) {
		var s = Math.pow(Math.sin((dec2 - dec1) * RAD / 2), 2) +
			Math.cos(dec1 * RAD) * Math.cos(dec2 * RAD) * Math.pow(Math.sin((ra2 - ra1) * RAD / 2), 2);
		return 2 * Math.asin(Math.min(1, Math.sqrt(s))) / RAD;
	}

	// -------------------------------------------------------------- popup ved klik på en ramme

	function closePopup() {
		if (popup) {
			popup.remove();
			popup = null;
		}
	}

	function renderPopup(hits, index) {
		var img = hits[index];
		var html = '<button type="button" class="atlas-skypop-close" aria-label="' + esc(t('CLOSE')) + '">×</button>';
		html += '<div class="atlas-skypop-title">' + esc(img.main || img.title) + '</div>';
		html += popupHtml(img);
		if (hits.length > 1) {
			html += '<div class="atlas-skypop-more">' + esc(fmt(t('MORE_HERE'), hits.length - 1)) + '</div><ul class="atlas-skypop-list">';
			hits.forEach(function (h, i) {
				if (i === index || i > 7) {
					return;
				}
				html += '<li><a href="#" data-hit="' + i + '"><img src="' + esc(h.thumb) + '" alt="" loading="lazy">' +
					'<span><strong>' + esc(h.main || h.title) + '</strong><br>' + esc(h.user) + ' · ' + esc(h.fov) + '</span></a></li>';
			});
			html += '</ul>';
		}
		popup.innerHTML = html;
		popup.querySelector('.atlas-skypop-close').addEventListener('click', closePopup);
		// Popuppen stopper klik i at boble op, så "Læg billedet på himlen" bindes direkte her
		var sky = popup.querySelector('.atlas-show-on-sky');
		if (sky) {
			sky.addEventListener('click', function (e) {
				e.preventDefault();
				showOnSky(img);
			});
		}
		Array.prototype.forEach.call(popup.querySelectorAll('[data-hit]'), function (a) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				renderPopup(hits, parseInt(a.getAttribute('data-hit'), 10));
			});
		});
	}

	function openPopup(hits, x, y) {
		closePopup();
		popup = document.createElement('div');
		popup.className = 'atlas-skypop';
		// Klik inde i popuppen må ikke nå kortet
		['mousedown', 'mouseup', 'click', 'wheel', 'touchstart'].forEach(function (ev) {
			popup.addEventListener(ev, function (e) { e.stopPropagation(); });
		});
		root.appendChild(popup);
		renderPopup(hits, 0);
		var maxX = root.clientWidth - popup.offsetWidth - 8;
		var maxY = root.clientHeight - popup.offsetHeight - 8;
		popup.style.left = Math.max(8, Math.min(x + 14, maxX)) + 'px';
		popup.style.top = Math.max(8, Math.min(y + 14, maxY)) + 'px';
	}

	// -------------------------------------------------------------- nulstil

	function resetSky() {
		if (!aladin || !start) {
			return;
		}
		closePopup();
		overlayNames.forEach(function (name) {
			try {
				aladin.removeImageLayer(name);
			} catch (e) { /* allerede fjernet */ }
		});
		overlayNames = [];
		aladin.setFoV(start.fov);
		aladin.gotoRaDec(start.ra, start.dec);
	}

	/** Lægger selve billedet ind på himlen ud fra dets WCS */
	function showOnSky(img) {
		if (!img || !aladin) {
			return;
		}
		try {
			var name = 'astronet-' + img.id;
			// solve-field tæller pixelrækker fra toppen af en JPG/PNG, Aladin (FITS-standard) fra bunden.
			// Spejl WCS'en lodret: y' = NAXIS2 + 1 - y
			var w = {};
			Object.keys(img.w).forEach(function (k) { w[k] = img.w[k]; });
			w.CRPIX2 = w.NAXIS2 + 1 - w.CRPIX2;
			w.CD1_2 = -w.CD1_2;
			w.CD2_2 = -w.CD2_2;
			var layer = A.image(img.full, { name: name, imgFormat: img.fmt, wcs: w });
			aladin.setOverlayImageLayer(layer, name);
			if (overlayNames.indexOf(name) < 0) {
				overlayNames.push(name);
			}
			closePopup();
			aladin.gotoRaDec(img.ra, img.dec);
			aladin.setFoV(Math.max(0.2, img.r * 2.4));
		} catch (e) {
			if (window.console) {
				console.warn('Astronet Atlas: kunne ikke lægge billedet på himlen', e);
			}
			window.open(img.full, '_blank');
		}
	}

	function initSky(data) {
		var focus = !!cfg.focusRa;
		var focusIds = {};
		(cfg.focusIds || '').split(',').forEach(function (id) { if (id) { focusIds[id] = true; } });
		images = data.images;

		// Startvisning: objektet (objektside), en position fra adressen (fx fra heatmap) eller zenit over Danmark nu
		var q = new URLSearchParams(window.location.search);
		if (focus) {
			start = { ra: parseFloat(cfg.focusRa), dec: parseFloat(cfg.focusDec), fov: parseFloat(cfg.focusFov) };
		} else if (q.has('ra') && q.has('dec')) {
			start = { ra: parseFloat(q.get('ra')), dec: parseFloat(q.get('dec')), fov: parseFloat(q.get('fov')) || 10 };
		} else {
			start = { ra: lst(new Date()), dec: LAT, fov: 140 };
		}

		aladin = A.aladin(root, {
			survey: 'P/DSS2/color',
			projection: start.fov > 60 ? 'AIT' : 'TAN',
			fov: start.fov,
			cooFrame: 'ICRS',
			showReticle: false,
			showSimbadPointerControl: false,
			showCooGridControl: true,
			showFullscreenControl: true,
			showLayersControl: true,
			showFrame: false
		});

		aladin.setFoV(start.fov);
		aladin.gotoRaDec(start.ra, start.dec);

		// Klik på himlen: vis billederne, hvis ramme klikket ligger inden for
		aladin.on('click', function (e) {
			if (!e || e.isDragging) {
				return;
			}
			var hits = imagesAt(e.ra, e.dec);
			if (hits.length) {
				openPopup(hits, e.x, e.y);
			} else {
				closePopup();
			}
		});

		// Heat-lag: hvert felt fyldes halvgennemsigtigt rødt, så overlap bliver rødere. Lægges under rammerne.
		heatLayer = A.graphicOverlay({ name: t('LAYER_HEAT'), color: 'rgba(0,0,0,0)', lineWidth: 1 });
		aladin.addOverlay(heatLayer);
		data.images.forEach(function (img) {
			var pts = heatOutline(img);
			if (pts && pts.length >= 3) {
				heatLayer.add(A.polygon(pts.map(function (p) { return [p[0], p[1]]; }),
					{ fill: true, fillColor: 'rgba(255, 35, 20, 0.15)', color: 'rgba(0,0,0,0)' }));
			}
		});
		setHeat(heatWanted());

		// Billedrammer
		var frames = A.graphicOverlay({ color: COLOR_IMG, lineWidth: 1.5, name: t('LAYER_FOOTPRINTS') });
		aladin.addOverlay(frames);
		var focusFrames = A.graphicOverlay({ color: COLOR_FOCUS, lineWidth: 2.5, name: t('LAYER_FOOTPRINTS') + ' ★' });
		if (focus) {
			aladin.addOverlay(focusFrames);
		}
		data.images.forEach(function (img) {
			byId[img.id] = img;
			if (img.c && img.c.length === 4) {
				(focusIds[img.id] ? focusFrames : frames).add(A.polygon(img.c));
			}
		});

		// Billedcentre (klik håndteres af popuppen ovenfor)
		var cat = A.catalog({ name: t('LAYER_IMAGES'), sourceSize: 12, color: COLOR_IMG, shape: 'circle' });
		aladin.addCatalog(cat);
		cat.addSources(data.images.map(function (img) {
			return A.source(img.ra, img.dec, { id: img.id });
		}));

		// Objektnavne: klik åbner objektsiden
		var objCat = A.catalog({
			name: t('LAYER_OBJECTS'), sourceSize: 8, color: COLOR_OBJ, shape: 'square',
			displayLabel: true, labelColumn: 'name', labelColor: COLOR_OBJ, labelFont: '12px sans-serif',
			onClick: function (source) {
				if (source && source.data && source.data.slug) {
					window.location.href = objectUrl(source.data.slug);
				}
			}
		});
		aladin.addCatalog(objCat);
		objCat.addSources(data.objects.filter(function (o) { return o.main > 0; }).map(function (o) {
			return A.source(o.ra, o.dec, { name: o.name, slug: o.slug });
		}));
	}

	// -------------------------------------------------------------- objektsidens galleri

	var toggle = document.querySelector('.atlas-labels-toggle');
	var gallery = document.getElementById('atlas-gallery');
	if (toggle && gallery) {
		toggle.addEventListener('click', function () {
			var on = gallery.classList.toggle('atlas-show-labels');
			toggle.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
	}

	document.addEventListener('click', function (e) {
		var link = e.target.closest ? e.target.closest('.atlas-show-on-sky') : null;
		if (link) {
			e.preventDefault();
			showOnSky(byId[link.getAttribute('data-id')]);
		}
	});

	var heatBtn = document.getElementById('atlas-heat-toggle');
	if (heatBtn) {
		heatBtn.setAttribute('aria-pressed', heatWanted() ? 'true' : 'false');
		heatBtn.addEventListener('click', function () {
			setHeat(heatBtn.getAttribute('aria-pressed') !== 'true');
		});
	}

	var resetBtn = document.getElementById('atlas-reset');
	if (resetBtn) {
		resetBtn.addEventListener('click', resetSky);
	}

	// -------------------------------------------------------------- start

	/** Venter op til 15 sek. på, at Aladin Lite er indlæst */
	function waitForAladin() {
		return new Promise(function (resolve, reject) {
			var tries = 0;
			(function check() {
				if (typeof window.A !== 'undefined' && window.A.init) {
					resolve(window.A);
				} else if (++tries > 75) {
					reject(new Error('Aladin Lite blev ikke indlæst'));
				} else {
					setTimeout(check, 200);
				}
			})();
		});
	}

	fetch(cfg.url, { credentials: 'same-origin' })
		.then(function (r) {
			if (!r.ok) {
				throw new Error('HTTP ' + r.status);
			}
			return r.json();
		})
		.then(function (data) {
			buildSidebar(data);
			return waitForAladin()
				.then(function () { return A.init; })
				.then(function () { initSky(data); });
		})
		.catch(function (err) {
			root.classList.add('atlas-error');
			root.textContent = t('LOAD_ERROR');
			if (window.console) {
				console.error('Astronet Atlas:', err);
			}
		});
})();
