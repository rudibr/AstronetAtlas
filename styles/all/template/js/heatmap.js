/**
 * Astronet Atlas – heatmap over hele himlen
 * Hvert billedes felt males halvgennemsigtigt rødt; jo flere billeder, jo mere rødt.
 * @license GNU General Public License, version 2 (GPL-2.0)
 */
(function () {
	'use strict';

	var canvas = document.getElementById('atlas-heat');
	if (!canvas) {
		return;
	}
	var cfg = canvas.dataset;
	var i18n = {};
	try {
		i18n = JSON.parse(document.getElementById('atlas-i18n').textContent);
	} catch (e) { /* ignoreres */ }

	var RAD = Math.PI / 180;
	var LAT = parseFloat(cfg.lat) || 56.0;

	// Akkumuleringsbuffer: 0,25° pr. pixel
	var AW = 1440, AH = 720;
	var UNIT = 3;                 // hvert billede lægger 3 til (max 85 overlap pr. pixel)
	// Plotområdet på det synlige lærred
	var M = { l: 62, r: 62, t: 38, b: 44 };
	var PW = canvas.width - M.l - M.r, PH = canvas.height - M.t - M.b;

	var counts = null;            // Uint8Array med antal billeder pr. akkumuleringspixel
	var maxCount = 1;
	var objects = [];

	function t(key) {
		return i18n[key] || key;
	}

	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(str).replace(/%(\d+\$)?[sd]/g, function () { return args[i++]; });
	}

	// ------------------------------------------------------------ projektion

	/** RA/Dec -> akkumuleringspixel. RA vokser mod venstre (24h til venstre, 0h til højre). */
	function toAcc(ra, dec) {
		return [(360 - ra) / 360 * AW, (90 - dec) / 180 * AH];
	}

	/** FITS-pixel (1-baseret) -> RA/Dec med TAN-projektion */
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

	function world2pix(w, ra, dec) {
		var ra0 = w.CRVAL1 * RAD, dec0 = w.CRVAL2 * RAD, a = ra * RAD, d = dec * RAD, dra = a - ra0;
		var cosc = Math.sin(dec0) * Math.sin(d) + Math.cos(dec0) * Math.cos(d) * Math.cos(dra);
		if (cosc <= 0) {
			return null;
		}
		var xi = Math.cos(d) * Math.sin(dra) / cosc / RAD;
		var eta = (Math.cos(dec0) * Math.sin(d) - Math.sin(dec0) * Math.cos(d) * Math.cos(dra)) / cosc / RAD;
		var det = w.CD1_1 * w.CD2_2 - w.CD1_2 * w.CD2_1;
		return [w.CRPIX1 + (w.CD2_2 * xi - w.CD1_2 * eta) / det, w.CRPIX2 + (-w.CD2_1 * xi + w.CD1_1 * eta) / det];
	}

	function inside(w, p) {
		return p && p[0] >= 0.5 && p[0] <= w.NAXIS1 + 0.5 && p[1] >= 0.5 && p[1] <= w.NAXIS2 + 0.5;
	}

	/** Billedets kant som RA/Dec-punkter (10 pr. side, så store felter bliver korrekt buede) */
	function outline(img) {
		var w = img.w;
		if (!w) {
			return (img.c || []).slice();
		}
		var X = w.NAXIS1 + 0.5, Y = w.NAXIS2 + 0.5, N = 10, pts = [], i;
		for (i = 0; i < N; i++) { pts.push(pix2world(w, 0.5 + (X - 0.5) * i / N, 0.5)); }
		for (i = 0; i < N; i++) { pts.push(pix2world(w, X, 0.5 + (Y - 0.5) * i / N)); }
		for (i = 0; i < N; i++) { pts.push(pix2world(w, X - (X - 0.5) * i / N, Y)); }
		for (i = 0; i < N; i++) { pts.push(pix2world(w, 0.5, Y - (Y - 0.5) * i / N)); }
		return pts;
	}

	// ------------------------------------------------------------ tegning

	function paintFootprint(ctx, img) {
		var w = img.w;
		// Felter omkring en himmelpol: mal et bånd fra feltets kant til polen
		var north = w && inside(w, world2pix(w, 0, 90));
		var south = w && inside(w, world2pix(w, 0, -90));
		var pts = outline(img);
		if (pts.length < 3) {
			return;
		}
		if (north || south) {
			var decs = pts.map(function (p) { return p[1]; });
			var edge = north ? Math.min.apply(null, decs) : Math.max.apply(null, decs);
			var y = toAcc(0, edge)[1];
			ctx.fillRect(0, north ? 0 : y, AW, north ? y : AH - y);
			return;
		}
		// Rul RA ud, så polygonen ikke springer over 0h/24h
		var xy = [], prev = null;
		pts.forEach(function (p) {
			var q = toAcc(p[0], p[1]);
			if (prev !== null) {
				while (q[0] - prev > AW / 2) { q[0] -= AW; }
				while (prev - q[0] > AW / 2) { q[0] += AW; }
			}
			prev = q[0];
			xy.push(q);
		});
		var minX = Math.min.apply(null, xy.map(function (q) { return q[0]; }));
		var maxX = Math.max.apply(null, xy.map(function (q) { return q[0]; }));
		[-AW, 0, AW].forEach(function (shift) {
			if (maxX + shift < 0 || minX + shift > AW) {
				return;
			}
			ctx.beginPath();
			xy.forEach(function (q, i) {
				if (i === 0) { ctx.moveTo(q[0] + shift, q[1]); } else { ctx.lineTo(q[0] + shift, q[1]); }
			});
			ctx.closePath();
			ctx.fill();
		});
	}

	function colour(v) {
		// Mørk rød -> klar rød
		return [34 + 221 * Math.pow(v, 0.75), 3 + 30 * v * v, 3 + 16 * v * v];
	}

	function render(data) {
		// 1. Akkumulér: hvert billede lægger UNIT til i alle pixels, det dækker
		var acc = document.createElement('canvas');
		acc.width = AW;
		acc.height = AH;
		var actx = acc.getContext('2d');
		actx.fillStyle = '#000';
		actx.fillRect(0, 0, AW, AH);
		actx.globalCompositeOperation = 'lighter';
		actx.fillStyle = 'rgb(' + UNIT + ',' + UNIT + ',' + UNIT + ')';
		data.images.forEach(function (img) { paintFootprint(actx, img); });

		var raw = actx.getImageData(0, 0, AW, AH).data;
		counts = new Uint8Array(AW * AH);
		maxCount = 1;
		for (var i = 0; i < counts.length; i++) {
			counts[i] = Math.round(raw[i * 4] / UNIT);
			if (counts[i] > maxCount) { maxCount = counts[i]; }
		}

		// 2. Blødgør og giv et svagt skær omkring hvert felt, så også små felter kan ses,
		//    og farvelæg logaritmisk, så enkelte billeder også står frem
		var soft = document.createElement('canvas');
		soft.width = AW;
		soft.height = AH;
		var sctx = soft.getContext('2d');
		sctx.filter = 'blur(10px)';
		sctx.drawImage(acc, 0, 0);
		var glow = sctx.getImageData(0, 0, AW, AH).data;
		sctx.filter = 'blur(1.5px)';
		sctx.clearRect(0, 0, AW, AH);
		sctx.drawImage(acc, 0, 0);
		var img = sctx.getImageData(0, 0, AW, AH);
		var px = img.data, logMax = Math.log(1 + maxCount);
		for (var j = 0; j < AW * AH; j++) {
			var c = Math.max(px[j * 4], Math.min(UNIT, glow[j * 4] * 4) * 0.45) / UNIT;
			var col = colour(c > 0 ? Math.log(1 + c) / logMax : 0);
			px[j * 4] = col[0];
			px[j * 4 + 1] = col[1];
			px[j * 4 + 2] = col[2];
			px[j * 4 + 3] = 255;
		}
		sctx.filter = 'none';
		sctx.putImageData(img, 0, 0);

		// 3. Tegn på det synlige lærred: varme, gitter, horisontlinje, akser
		var ctx = canvas.getContext('2d');
		ctx.fillStyle = '#0b0202';
		ctx.fillRect(0, 0, canvas.width, canvas.height);
		ctx.imageSmoothingEnabled = true;
		ctx.drawImage(soft, M.l, M.t, PW, PH);

		// Himmel, der aldrig kommer over horisonten fra Danmark
		var hy = M.t + (90 - (LAT - 90)) / 180 * PH;
		ctx.fillStyle = 'rgba(0, 0, 0, 0.45)';
		ctx.fillRect(M.l, hy, PW, M.t + PH - hy);

		ctx.lineWidth = 1;
		ctx.strokeStyle = 'rgba(255, 255, 255, 0.10)';
		for (var h = 0; h <= 24; h++) {
			var x = M.l + (24 - h) / 24 * PW;
			ctx.beginPath(); ctx.moveTo(x, M.t); ctx.lineTo(x, M.t + PH); ctx.stroke();
		}
		for (var d = -80; d <= 80; d += 10) {
			var y = M.t + (90 - d) / 180 * PH;
			ctx.strokeStyle = d === 0 ? 'rgba(255, 255, 255, 0.22)' : 'rgba(255, 255, 255, 0.10)';
			ctx.beginPath(); ctx.moveTo(M.l, y); ctx.lineTo(M.l + PW, y); ctx.stroke();
		}

		ctx.setLineDash([8, 6]);
		ctx.strokeStyle = 'rgba(255, 255, 255, 0.55)';
		ctx.beginPath(); ctx.moveTo(M.l, hy); ctx.lineTo(M.l + PW, hy); ctx.stroke();
		ctx.setLineDash([]);
		ctx.fillStyle = 'rgba(255, 255, 255, 0.7)';
		ctx.font = '15px sans-serif';
		ctx.textAlign = 'left';
		ctx.fillText(t('HEAT_HORIZON'), M.l + 8, hy + 20);

		ctx.strokeStyle = 'rgba(255, 255, 255, 0.35)';
		ctx.strokeRect(M.l + 0.5, M.t + 0.5, PW - 1, PH - 1);

		ctx.fillStyle = '#c9c9c9';
		ctx.font = '15px sans-serif';
		ctx.textAlign = 'center';
		for (var hh = 0; hh < 24; hh++) {
			ctx.fillText((23 - hh + 24) % 24 + 'h', M.l + (hh + 0.5) / 24 * PW, M.t - 12);
			ctx.fillText((23 - hh + 24) % 24 + 'h', M.l + (hh + 0.5) / 24 * PW, M.t + PH + 26);
		}
		ctx.textAlign = 'right';
		for (var dd = -80; dd <= 80; dd += 20) {
			var ly = M.t + (90 - dd) / 180 * PH + 5;
			ctx.fillText(dd + '°', M.l - 10, ly);
			ctx.textAlign = 'left';
			ctx.fillText(dd + '°', M.l + PW + 10, ly);
			ctx.textAlign = 'right';
		}

		// Farveskala
		var leg = document.getElementById('atlas-heat-legend');
		if (leg) {
			var lctx = leg.getContext('2d');
			for (var k = 0; k < leg.width; k++) {
				var cc = colour(k / (leg.width - 1));
				lctx.fillStyle = 'rgb(' + Math.round(cc[0]) + ',' + Math.round(cc[1]) + ',' + Math.round(cc[2]) + ')';
				lctx.fillRect(k, 0, 1, leg.height);
			}
		}
		var maxEl = document.getElementById('atlas-heat-max');
		if (maxEl) {
			maxEl.textContent = fmt(t('HEAT_LEGEND'), maxCount);
		}
		var stats = document.getElementById('atlas-heat-stats');
		if (stats) {
			var users = {};
			data.images.forEach(function (im) { users[im.uid] = true; });
			stats.textContent = fmt(t('STATS_JS'), data.images.length, data.objects.length, Object.keys(users).length);
		}
	}

	// ------------------------------------------------------------ mus

	function skyAt(ev) {
		var r = canvas.getBoundingClientRect();
		var x = (ev.clientX - r.left) * canvas.width / r.width - M.l;
		var y = (ev.clientY - r.top) * canvas.height / r.height - M.t;
		if (x < 0 || y < 0 || x > PW || y > PH) {
			return null;
		}
		return { ra: 360 - x / PW * 360, dec: 90 - y / PH * 180 };
	}

	function hms(ra) {
		var h = ra / 15, hh = Math.floor(h), mm = Math.round((h - hh) * 60);
		if (mm === 60) { hh = (hh + 1) % 24; mm = 0; }
		return hh + 'h ' + (mm < 10 ? '0' : '') + mm + 'm';
	}

	function nearestObject(ra, dec) {
		var best = null, bestD = 1.5;
		objects.forEach(function (o) {
			var dra = (ra - o.ra) * Math.cos(dec * RAD), d = Math.sqrt(dra * dra + (dec - o.dec) * (dec - o.dec));
			if (d < bestD && o.main > 0) { best = o; bestD = d; }
		});
		return best;
	}

	var tip = document.getElementById('atlas-heat-tip');
	var wrap = document.getElementById('atlas-heat-wrap');

	canvas.addEventListener('mousemove', function (ev) {
		var s = skyAt(ev);
		if (!s || !counts) {
			tip.style.display = 'none';
			return;
		}
		var ax = Math.min(AW - 1, Math.floor((360 - s.ra) / 360 * AW));
		var ay = Math.min(AH - 1, Math.floor((90 - s.dec) / 180 * AH));
		var n = counts[ay * AW + ax];
		var obj = nearestObject(s.ra, s.dec);
		var text = 'RA ' + hms(s.ra) + ' · Dec ' + (s.dec >= 0 ? '+' : '−') + Math.abs(Math.round(s.dec)) + '° · ' +
			fmt(t('HEAT_COUNT'), n) + (obj ? ' · ' + obj.name : '') + (n ? ' — ' + t('HEAT_CLICK') : '');
		tip.textContent = text;
		tip.style.display = 'block';
		var wr = wrap.getBoundingClientRect();
		var left = ev.clientX - wr.left + 14;
		if (left + tip.offsetWidth > wr.width - 4) {
			left = ev.clientX - wr.left - tip.offsetWidth - 14;
		}
		tip.style.left = left + 'px';
		tip.style.top = (ev.clientY - wr.top + 14) + 'px';
	});
	canvas.addEventListener('mouseleave', function () { tip.style.display = 'none'; });

	canvas.addEventListener('click', function (ev) {
		var s = skyAt(ev);
		if (!s) {
			return;
		}
		var obj = nearestObject(s.ra, s.dec);
		var sep = cfg.mapUrl.indexOf('?') >= 0 ? '&' : '?';
		window.location.href = cfg.mapUrl + sep + 'ra=' + (obj ? obj.ra : s.ra).toFixed(3) +
			'&dec=' + (obj ? obj.dec : s.dec).toFixed(3) + '&fov=' + (obj ? 3 : 15);
	});

	// ------------------------------------------------------------ start

	fetch(cfg.url, { credentials: 'same-origin' })
		.then(function (r) {
			if (!r.ok) {
				throw new Error('HTTP ' + r.status);
			}
			return r.json();
		})
		.then(function (data) {
			objects = data.objects || [];
			render(data);
		})
		.catch(function (err) {
			var ctx = canvas.getContext('2d');
			ctx.fillStyle = '#ccc';
			ctx.font = '20px sans-serif';
			ctx.fillText(t('LOAD_ERROR'), 40, 60);
			if (window.console) {
				console.error('Astronet Atlas heatmap:', err);
			}
		});
})();
