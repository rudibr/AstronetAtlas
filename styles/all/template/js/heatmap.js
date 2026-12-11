/**
 * Astronet Atlas – heatmap over hele himlen
 * Hvert billedes felt males halvgennemsigtigt rødt med et blødt skær; jo flere billeder, jo mere rødt.
 * Kan zoomes (musehjul/knapper) og flyttes (træk). Ved hver zoom tegnes udsnittet i fuld opløsning.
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
	var MAX_ZOOM = 32;

	// Akkumuleringsbuffer for det synlige udsnit (altid 2:1 som plotområdet)
	var AW = 1440, AH = 720;
	var UNIT = 3;                 // hvert billede lægger 3 til (max 85 overlap pr. pixel)
	// Lærredet følger skærmens størrelse og opløsning, så tekst og knapper har normal størrelse på mobil
	var U = 1;                    // 1 CSS-pixel i lærredspixels (devicePixelRatio)
	var FS = 13;                  // skriftstørrelse i lærredspixels
	var FONT = '13px sans-serif';
	var M = { l: 62, r: 62, t: 30, b: 34 };
	var PW = 0, PH = 0;
	var ctx = canvas.getContext('2d');

	function layout() {
		U = Math.min(2, window.devicePixelRatio || 1);
		var cssW = Math.max(280, canvas.parentNode.clientWidth - 16);
		var small = cssW < 640;
		FS = Math.round((small ? 10.5 : 13) * U);
		FONT = FS + 'px sans-serif';
		M = { l: (small ? 34 : 56) * U, r: (small ? 34 : 56) * U, t: (small ? 18 : 28) * U, b: (small ? 22 : 32) * U };
		canvas.width = Math.round(cssW * U);
		PW = canvas.width - M.l - M.r;
		PH = Math.round(PW / 2);              // himlen er 360° × 180°: altid 2:1
		canvas.height = PH + M.t + M.b;
		canvas.style.width = cssW + 'px';
		canvas.style.height = Math.round(canvas.height / U) + 'px';
		var ctl = document.querySelector('.atlas-heat-controls');
		if (ctl) {
			ctl.style.top = Math.round(8 + M.t / U + 6) + 'px';
			ctl.style.right = Math.round(8 + M.r / U + 6) + 'px';
			ctl.classList.toggle('atlas-heat-controls-small', small);
		}
	}
	layout();

	var data = null;           // det, der tegnes (efter fotograf-filteret)
	var allData = null;
	var objects = [];
	var view = { ra: 180, dec: 0, z: 1 };
	var rendered = null;          // { view, heat (lærred), counts }
	var globalMax = 1;            // højeste antal på hele himlen (farveskalaen ændrer sig ikke ved zoom)

	function t(key) {
		return i18n[key] || key;
	}

	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(str).replace(/%(\d+\$)?[sd]/g, function () { return args[i++]; });
	}

	// ------------------------------------------------------------ udsnit

	function spans(v) {
		return { ra: 360 / v.z, dec: 180 / v.z };
	}

	function clampView(v) {
		v.z = Math.max(1, Math.min(MAX_ZOOM, v.z));
		var s = spans(v);
		v.dec = Math.max(-90 + s.dec / 2, Math.min(90 - s.dec / 2, v.dec));
		v.ra = ((v.ra % 360) + 360) % 360;
		return v;
	}

	function edges(v) {
		var s = spans(v);
		return { raLeft: v.ra + s.ra / 2, decTop: v.dec + s.dec / 2, sra: s.ra, sdec: s.dec };
	}

	/** RA/Dec -> akkumuleringspixel i et udsnit. RA vokser mod venstre. */
	function toAcc(e, ra, dec) {
		var dra = (((e.raLeft - ra) % 360) + 360) % 360;
		return [dra / e.sra * AW, (e.decTop - dec) / e.sdec * AH];
	}

	/** Position i plotområdet (0..PW / 0..PH) -> himmel i det aktuelle udsnit */
	function plotToSky(sx, sy) {
		var e = edges(view);
		return { ra: (((e.raLeft - sx / PW * e.sra) % 360) + 360) % 360, dec: e.decTop - sy / PH * e.sdec };
	}

	// ------------------------------------------------------------ WCS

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

	/** Billedets kant som RA/Dec-punkter (beregnes én gang pr. billede) */
	function prepare(img) {
		var w = img.w, pts = [];
		if (w) {
			var X = w.NAXIS1 + 0.5, Y = w.NAXIS2 + 0.5, N = 10, i;
			for (i = 0; i < N; i++) { pts.push(pix2world(w, 0.5 + (X - 0.5) * i / N, 0.5)); }
			for (i = 0; i < N; i++) { pts.push(pix2world(w, X, 0.5 + (Y - 0.5) * i / N)); }
			for (i = 0; i < N; i++) { pts.push(pix2world(w, X - (X - 0.5) * i / N, Y)); }
			for (i = 0; i < N; i++) { pts.push(pix2world(w, 0.5, Y - (Y - 0.5) * i / N)); }
			img._north = inside(w, world2pix(w, 0, 90));
			img._south = inside(w, world2pix(w, 0, -90));
		} else {
			pts = (img.c || []).slice();
		}
		img._pts = pts;
		var decs = pts.map(function (p) { return p[1]; });
		img._decMin = decs.length ? Math.min.apply(null, decs) : 0;
		img._decMax = decs.length ? Math.max.apply(null, decs) : 0;
	}

	// ------------------------------------------------------------ tegning af varmen

	function paintFootprint(actx, e, img) {
		var pts = img._pts;
		if (!pts || pts.length < 3) {
			return;
		}
		// Hurtigt fravalg: felter helt uden for udsnittets deklination
		if (img._decMax < e.decTop - e.sdec - 1 || img._decMin > e.decTop + 1) {
			return;
		}
		if (img._north || img._south) {
			var y = toAcc(e, 0, img._north ? img._decMin : img._decMax)[1];
			if (img._north) {
				actx.fillRect(0, -1, AW, y + 1);
			} else {
				actx.fillRect(0, y, AW, AH - y + 1);
			}
			return;
		}
		var full = 360 / e.sra * AW;          // en hel omgang i akkumuleringspixels
		var xy = [], prev = null;
		pts.forEach(function (p) {
			var q = toAcc(e, p[0], p[1]);
			if (prev !== null) {
				while (q[0] - prev > full / 2) { q[0] -= full; }
				while (prev - q[0] > full / 2) { q[0] += full; }
			}
			prev = q[0];
			xy.push(q);
		});
		var minX = Infinity, maxX = -Infinity;
		xy.forEach(function (q) { minX = Math.min(minX, q[0]); maxX = Math.max(maxX, q[0]); });
		[-full, 0, full].forEach(function (shift) {
			if (maxX + shift < -40 || minX + shift > AW + 40) {
				return;
			}
			actx.beginPath();
			xy.forEach(function (q, i) {
				if (i === 0) { actx.moveTo(q[0] + shift, q[1]); } else { actx.lineTo(q[0] + shift, q[1]); }
			});
			actx.closePath();
			actx.fill();
		});
	}

	var ALPHA = 0.15;                       // samme gennemsigtighed pr. billede som heat-laget på himmelkortet
	var BG = [8, 9, 14], RED = [255, 35, 20];

	/** n billeder oven på hinanden -> farve. 1 billede = svag rød, mange = mættet rød. */
	function colourFor(n) {
		var a = n > 0 ? 1 - Math.pow(1 - ALPHA, n) : 0;
		return [BG[0] + (RED[0] - BG[0]) * a, BG[1] + (RED[1] - BG[1]) * a, BG[2] + (RED[2] - BG[2]) * a];
	}

	function accumulate(v) {
		var e = edges(v);
		var acc = document.createElement('canvas');
		acc.width = AW;
		acc.height = AH;
		var actx = acc.getContext('2d');
		actx.fillStyle = '#000';
		actx.fillRect(0, 0, AW, AH);
		actx.globalCompositeOperation = 'lighter';
		actx.fillStyle = 'rgb(' + UNIT + ',' + UNIT + ',' + UNIT + ')';
		data.images.forEach(function (img) { paintFootprint(actx, e, img); });
		return acc;
	}

	function blurred(acc, px) {
		var c = document.createElement('canvas');
		c.width = AW;
		c.height = AH;
		var cx = c.getContext('2d');
		cx.filter = 'blur(' + px + 'px)';
		cx.drawImage(acc, 0, 0);
		return cx.getImageData(0, 0, AW, AH).data;
	}

	/** Tegner et udsnit i fuld opløsning: tællinger, kerne og to lag skær */
	function renderHeat(v) {
		var acc = accumulate(v);
		var raw = acc.getContext('2d').getImageData(0, 0, AW, AH).data;
		var counts = new Uint8Array(AW * AH), maxCount = 0, i;
		for (i = 0; i < counts.length; i++) {
			counts[i] = Math.round(raw[i * 4] / UNIT);
			if (counts[i] > maxCount) { maxCount = counts[i]; }
		}
		if (v.z === 1) {
			globalMax = Math.max(1, maxCount);
		}

		var core = blurred(acc, 0.7);   // kun en smule udglatning af kanterne

		var heat = document.createElement('canvas');
		heat.width = AW;
		heat.height = AH;
		var hctx = heat.getContext('2d');
		var out = hctx.createImageData(AW, AH);
		var px = out.data;
		for (i = 0; i < AW * AH; i++) {
			var n = core[i * 4] / UNIT;
			px[i * 4] = RED[0];
			px[i * 4 + 1] = RED[1];
			px[i * 4 + 2] = RED[2];
			px[i * 4 + 3] = n > 0 ? Math.round(255 * (1 - Math.pow(1 - ALPHA, n))) : 0;
		}
		hctx.putImageData(out, 0, 0);
		rendered = { view: { ra: v.ra, dec: v.dec, z: v.z }, heat: heat, counts: counts };
	}

	// ------------------------------------------------------------ gitter og akser

	var RA_STEPS = [90, 45, 30, 15, 7.5, 3.75, 2.5, 1.25, 0.5, 0.25, 0.125];  // 6h, 3h, 2h, 1h, 30m … 30s
	var DEC_STEPS = [30, 20, 10, 5, 2, 1, 0.5, 0.25, 0.1, 0.05];

	function pickStep(steps, span, target) {
		for (var i = 0; i < steps.length; i++) {
			if (span / steps[i] >= target) {
				return steps[i];
			}
		}
		return steps[steps.length - 1];
	}

	function raLabel(ra, step) {
		var secs = Math.round(((ra % 360) + 360) % 360 / 15 * 3600);
		var h = Math.floor(secs / 3600) % 24, m = Math.floor(secs % 3600 / 60), s = secs % 60;
		var mm = (m < 10 ? '0' : '') + m;
		if (step >= 15) { return h + 'h'; }
		if (step >= 0.25) { return h + 'h' + mm + 'm'; }
		return h + 'h' + mm + 'm' + (s < 10 ? '0' : '') + s + 's';
	}

	function decLabel(dec, step) {
		var digits = step >= 1 ? 0 : step >= 0.1 ? 1 : 2;
		var txt = Math.abs(dec).toFixed(digits);
		var sign = Number(txt) === 0 ? '' : (dec > 0 ? '+' : '−');
		return sign + txt + '°';
	}

	function drawFrame(v) {
		var e = edges(v), ra, x, d, y;
		ctx.save();
		ctx.beginPath();
		ctx.rect(M.l, M.t, PW, PH);
		ctx.clip();

		// Himmel, der aldrig kommer over horisonten fra Danmark
		var hy = M.t + (e.decTop - (LAT - 90)) / e.sdec * PH;
		if (hy < M.t + PH) {
			var top = Math.max(M.t, hy);
			ctx.fillStyle = 'rgba(0, 0, 0, 0.45)';
			ctx.fillRect(M.l, top, PW, M.t + PH - top);
		}

		// Antal etiketter efter pladsen, så de ikke overlapper på smalle skærme
		var raStep = pickStep(RA_STEPS, e.sra, Math.max(3, Math.min(10, PW / (FS * 4.5))));
		var decStep = pickStep(DEC_STEPS, e.sdec, Math.max(3, Math.min(8, PH / (FS * 2.6))));
		var raStart = Math.ceil((e.raLeft - e.sra) / raStep) * raStep;
		var decStart = Math.ceil((e.decTop - e.sdec) / decStep) * decStep;
		ctx.lineWidth = 1;
		ctx.strokeStyle = 'rgba(255, 255, 255, 0.10)';
		for (ra = raStart; ra <= e.raLeft + 1e-9; ra += raStep) {
			x = M.l + (e.raLeft - ra) / e.sra * PW;
			ctx.beginPath(); ctx.moveTo(x, M.t); ctx.lineTo(x, M.t + PH); ctx.stroke();
		}
		for (d = decStart; d <= e.decTop + 1e-9; d += decStep) {
			y = M.t + (e.decTop - d) / e.sdec * PH;
			ctx.strokeStyle = Math.abs(d) < 1e-9 ? 'rgba(255, 255, 255, 0.22)' : 'rgba(255, 255, 255, 0.10)';
			ctx.beginPath(); ctx.moveTo(M.l, y); ctx.lineTo(M.l + PW, y); ctx.stroke();
		}

		if (hy > M.t && hy < M.t + PH) {
			ctx.setLineDash([8, 6]);
			ctx.strokeStyle = 'rgba(255, 255, 255, 0.55)';
			ctx.beginPath(); ctx.moveTo(M.l, hy); ctx.lineTo(M.l + PW, hy); ctx.stroke();
			ctx.setLineDash([]);
			ctx.fillStyle = 'rgba(255, 255, 255, 0.7)';
			ctx.font = FONT;
			ctx.textAlign = 'left';
			ctx.fillText(t('HEAT_HORIZON'), M.l + 6 * U, hy + FS + 4 * U);
		}
		ctx.restore();

		ctx.strokeStyle = 'rgba(255, 255, 255, 0.35)';
		ctx.strokeRect(M.l + 0.5, M.t + 0.5, PW - 1, PH - 1);

		// Akseetiketter
		ctx.fillStyle = '#c9c9c9';
		ctx.font = FONT;
		ctx.textAlign = 'center';
		for (ra = raStart; ra <= e.raLeft + 1e-9; ra += raStep) {
			x = M.l + (e.raLeft - ra) / e.sra * PW;
			if (x < M.l + 2 * FS || x > M.l + PW - 2 * FS) { continue; }
			var lab = raLabel(ra, raStep);
			ctx.fillText(lab, x, M.t - 6 * U);
			ctx.fillText(lab, x, M.t + PH + FS + 4 * U);
		}
		for (d = decStart; d <= e.decTop + 1e-9; d += decStep) {
			y = M.t + (e.decTop - d) / e.sdec * PH;
			if (y < M.t + FS || y > M.t + PH - 4 * U) { continue; }
			var dl = decLabel(d, decStep);
			ctx.textAlign = 'right';
			ctx.fillText(dl, M.l - 5 * U, y + FS * 0.35);
			ctx.textAlign = 'left';
			ctx.fillText(dl, M.l + PW + 5 * U, y + FS * 0.35);
		}

		var zl = document.getElementById('atlas-heat-zoomlevel');
		if (zl) {
			zl.textContent = v.z > 1.01 ? '×' + (Math.round(v.z * 10) / 10) : '';
		}
	}

	function clearCanvas() {
		ctx.fillStyle = '#05060a';
		ctx.fillRect(0, 0, canvas.width, canvas.height);
	}

	/** Endelig tegning: varmen i fuld opløsning for det aktuelle udsnit */
	function draw() {
		renderHeat(view);
		clearCanvas();
		ctx.fillStyle = 'rgb(' + BG.join(',') + ')';
		ctx.fillRect(M.l, M.t, PW, PH);
		drawMilkyWay(view);
		drawStars(view);
		ctx.imageSmoothingEnabled = true;
		ctx.drawImage(rendered.heat, M.l, M.t, PW, PH);
		drawFrame(view);
		drawSkyLines(view);
	}

	/** Hurtig forhåndsvisning under træk/zoom: den sidst tegnede varme flyttes/skaleres */
	function preview() {
		if (!rendered) {
			return;
		}
		var cur = edges(view), old = edges(rendered.view);
		var dra = ((((cur.raLeft - old.raLeft) % 360) + 540) % 360) - 180;
		var x = M.l + dra / cur.sra * PW;
		var y = M.t + (cur.decTop - old.decTop) / cur.sdec * PH;
		var w = PW * old.sra / cur.sra, h = PH * old.sdec / cur.sdec;
		clearCanvas();
		ctx.save();
		ctx.beginPath();
		ctx.rect(M.l, M.t, PW, PH);
		ctx.clip();
		ctx.fillStyle = 'rgb(' + BG.join(',') + ')';
		ctx.fillRect(M.l, M.t, PW, PH);
		ctx.restore();
		drawMilkyWay(view);
		drawStars(view);
		ctx.save();
		ctx.beginPath();
		ctx.rect(M.l, M.t, PW, PH);
		ctx.clip();
		ctx.drawImage(rendered.heat, x, y, w, h);
		ctx.restore();
		drawFrame(view);
		drawSkyLines(view);
	}

	var timer = null;
	function schedule(delay) {
		preview();
		clearTimeout(timer);
		timer = setTimeout(draw, delay === undefined ? 120 : delay);
	}

	// ------------------------------------------------------------ mælkevej, stjernebilleder og grænser

	var CONST_KEY = 'astronetAtlasConst';
	var BORDERS_KEY = 'astronetAtlasBorders';
	var MW_KEY = 'astronetAtlasMilkyWay';
	var CONST_LANG_KEY = 'astronetAtlasConstLang';
	var STARS_KEY = 'astronetAtlasStars';
	var constData = null;
	var mwData = null;
	var starData = null;

	/** Stjernefarve ud fra B-V: blå -> hvid -> gul -> orange */
	function starColour(bv) {
		var stops = [[-0.3, [155, 180, 255]], [0.0, [205, 220, 255]], [0.4, [250, 248, 245]], [0.8, [255, 232, 190]], [1.4, [255, 200, 140]], [2.0, [255, 175, 110]]];
		if (bv <= stops[0][0]) { return stops[0][1]; }
		for (var i = 1; i < stops.length; i++) {
			if (bv <= stops[i][0]) {
				var t = (bv - stops[i - 1][0]) / (stops[i][0] - stops[i - 1][0]), a = stops[i - 1][1], b = stops[i][1];
				return [0, 1, 2].map(function (k) { return Math.round(a[k] + (b[k] - a[k]) * t); });
			}
		}
		return stops[stops.length - 1][1];
	}

	function drawStars(v) {
		if (!starData || !isOn('atlas-stars-toggle')) {
			return;
		}
		var e = edges(v);
		// Svage stjerner kun når man zoomer ind, så hele himlen ikke drukner
		var ppd = PW * v.z / 360 / U;     // CSS-pixels pr. grad
		var limit = ppd < 1.6 ? 4.5 : ppd < 4.5 ? 5 : ppd < 8 ? 5.6 : 6.5;
		var scale = Math.min(1.6, 0.5 + ppd * 0.15);
		ctx.save();
		ctx.beginPath();
		ctx.rect(M.l, M.t, PW, PH);
		ctx.clip();
		var full = 360 / e.sra * PW;
		starData.stars.forEach(function (st) {
			if (st[2] > limit) {
				return;
			}
			var x = M.l + ((((e.raLeft - st[0]) % 360) + 360) % 360) / e.sra * PW;
			if (x > M.l + PW + 4) { x -= full; }
			var y = M.t + (e.decTop - st[1]) / e.sdec * PH;
			if (x < M.l - 4 || y < M.t - 4 || y > M.t + PH + 4) {
				return;
			}
			var r = Math.max(0.45, (6.6 - st[2]) * 0.42) * scale * U;
			var c = starColour(st[3]);
			ctx.fillStyle = 'rgba(' + c[0] + ',' + c[1] + ',' + c[2] + ',' + Math.min(1, 0.45 + (6 - st[2]) * 0.12) + ')';
			ctx.beginPath();
			ctx.arc(x, y, r, 0, 2 * Math.PI);
			ctx.fill();
		});
		ctx.restore();
	}

	function store(key, value) {
		try {
			if (value === undefined) {
				return window.localStorage.getItem(key);
			}
			window.localStorage.setItem(key, value);
		} catch (e) { /* privat tilstand o.l. */ }
		return null;
	}

	function isOn(id) {
		var b = document.getElementById(id);
		return !!b && b.getAttribute('aria-pressed') === 'true';
	}

	/** Himmelpunkter -> plotkoordinater, rullet ud over 0h/24h. Returnerer [punkter, fuld omgang i pixels]. */
	function toPlot(e, pts) {
		var full = 360 / e.sra * PW, out = [], prev = null;
		pts.forEach(function (p) {
			var x = M.l + ((((e.raLeft - p[0]) % 360) + 360) % 360) / e.sra * PW;
			if (prev !== null) {
				while (x - prev > full / 2) { x -= full; }
				while (prev - x > full / 2) { x += full; }
			}
			prev = x;
			out.push([x, M.t + (e.decTop - p[1]) / e.sdec * PH]);
		});
		return [out, full];
	}

	/** Kalder fn(dx) for hver forskydning (-1, 0, +1 omgang), hvor punkterne rammer plotområdet */
	function eachShift(xy, full, fn) {
		var minX = Infinity, maxX = -Infinity;
		xy.forEach(function (q) { minX = Math.min(minX, q[0]); maxX = Math.max(maxX, q[0]); });
		[-full, 0, full].forEach(function (dx) {
			if (maxX + dx >= M.l - 2 && minX + dx <= M.l + PW + 2) {
				fn(dx);
			}
		});
	}

	function drawMilkyWay(v) {
		if (!mwData || !isOn('atlas-mw-toggle')) {
			return;
		}
		var e = edges(v);
		ctx.save();
		ctx.beginPath();
		ctx.rect(M.l, M.t, PW, PH);
		ctx.clip();
		ctx.fillStyle = 'rgba(185, 200, 255, 0.05)';      // fem lag oven på hinanden: kernen bliver lysest
		mwData.levels.forEach(function (level) {
			level.forEach(function (poly) {
				var poleY = M.t + (e.decTop - 90) / e.sdec * PH;
				var rings = poly.map(function (ring) {
					var r = toPlot(e, ring), pts = r[0];
					// En ring, der går hele vejen rundt om himlen (Mælkevejens kanter), lukkes over nordpolen
					// i stedet for tværs over kortet. Begge kanter lukkes samme vej, så evenodd fylder båndet imellem.
					if (pts.length > 2 && Math.abs(pts[pts.length - 1][0] - pts[0][0]) > r[1] / 2) {
						pts = pts.concat([[pts[pts.length - 1][0], poleY], [pts[0][0], poleY]]);
					}
					return [pts, r[1]];
				});
				// Alle forskudte kopier i én sti, så polkapperne fra ringene rundt om himlen går lige op
				ctx.beginPath();
				[-rings[0][1], 0, rings[0][1]].forEach(function (dx) {
					rings.forEach(function (r) {
						r[0].forEach(function (q, i) {
							if (i === 0) { ctx.moveTo(q[0] + dx, q[1]); } else { ctx.lineTo(q[0] + dx, q[1]); }
						});
						ctx.closePath();
					});
				});
				ctx.fill('evenodd');
			});
		});
		ctx.restore();
	}

	function strokeLines(e, lines, colour, width) {
		ctx.strokeStyle = colour;
		ctx.lineWidth = width;
		lines.forEach(function (line) {
			if (line.length < 2) {
				return;
			}
			var r = toPlot(e, line);
			eachShift(r[0], r[1], function (dx) {
				ctx.beginPath();
				r[0].forEach(function (q, i) {
					if (i === 0) { ctx.moveTo(q[0] + dx, q[1]); } else { ctx.lineTo(q[0] + dx, q[1]); }
				});
				ctx.stroke();
			});
		});
	}

	function drawSkyLines(v) {
		var showConst = isOn('atlas-const-toggle'), showBorders = isOn('atlas-borders-toggle');
		if (!constData || !(showConst || showBorders)) {
			return;
		}
		var e = edges(v);
		ctx.save();
		ctx.beginPath();
		ctx.rect(M.l, M.t, PW, PH);
		ctx.clip();
		if (showBorders) {
			ctx.setLineDash([4 * U, 3 * U]);
			strokeLines(e, constData.borders || [], 'rgba(110, 200, 170, 0.45)', 1 * U);
			ctx.setLineDash([]);
		}
		if (showConst) {
			var segs = [];
			constData.constellations.forEach(function (c) { segs = segs.concat(c.lines); });
			strokeLines(e, segs, 'rgba(120, 160, 255, 0.6)', 1.2 * U);
		}
		// Navne: kun de store ved hele himlen, flere når man zoomer ind
		// Navne efter hvor meget plads der er: ingen på en lille skærm med hele himlen, flere når man zoomer ind
		var ppd = PW * v.z / 360 / U;
		var maxRank = ppd < 1.6 ? 0 : ppd < 4.5 ? 1 : ppd < 10 ? 2 : 3;
		var lang = (document.getElementById('atlas-const-lang') || {}).value || cfg.lang || 'en';
		ctx.font = FONT;
		ctx.textAlign = 'center';
		ctx.fillStyle = 'rgba(165, 195, 255, 0.9)';
		constData.constellations.forEach(function (c) {
			if (c.rank > maxRank) {
				return;
			}
			var r = toPlot(e, [[c.ra, c.dec]]);
			var name = lang === 'da' ? c.da : c.en;
			var half = ctx.measureText(name).width / 2 + 3 * U;
			eachShift(r[0], r[1], function (dx) {
				// Hold navnet inde i kortet, så det ikke skæres over ved kanten
				var x = Math.max(M.l + half, Math.min(M.l + PW - half, r[0][0][0] + dx));
				ctx.fillText(name, x, r[0][0][1]);
			});
		});
		ctx.restore();
	}

	function loadJson(url) {
		return fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); });
	}

	/** Knapperne: tænd/sluk, hent data første gang, og husk valget (samme valg som på himmelkortet) */
	function setupSkyButtons() {
		var sel = document.getElementById('atlas-const-lang');
		if (sel) {
			sel.value = store(CONST_LANG_KEY) || cfg.lang || 'en';
			sel.addEventListener('change', function () {
				store(CONST_LANG_KEY, sel.value);
				schedule(0);
			});
		}
		[['atlas-const-toggle', CONST_KEY, 'const'], ['atlas-borders-toggle', BORDERS_KEY, 'const'], ['atlas-stars-toggle', STARS_KEY, 'stars'], ['atlas-mw-toggle', MW_KEY, 'mw']].forEach(function (b) {
			var btn = document.getElementById(b[0]);
			if (!btn) {
				return;
			}
			function apply(on) {
				btn.setAttribute('aria-pressed', on ? 'true' : 'false');
				store(b[1], on ? 'on' : 'off');
				if (!on) {
					schedule(0);
					return;
				}
				var need = b[2] === 'mw' ? (mwData ? null : cfg.mwUrl)
					: b[2] === 'stars' ? (starData ? null : cfg.starsUrl)
					: (constData ? null : cfg.constUrl);
				if (!need) {
					schedule(0);
					return;
				}
				loadJson(need).then(function (d) {
					if (b[2] === 'mw') { mwData = d; } else if (b[2] === 'stars') { starData = d; } else { constData = d; }
					schedule(0);
				}).catch(function (err) {
					if (window.console) {
						console.error('Astronet Atlas heatmap:', err);
					}
				});
			}
			btn.addEventListener('click', function () { apply(btn.getAttribute('aria-pressed') !== 'true'); });
			if (store(b[1]) === 'on') {
				apply(true);
			}
		});
	}

	// ------------------------------------------------------------ zoom og træk

	function canvasPoint(ev) {
		var r = canvas.getBoundingClientRect();
		return {
			x: (ev.clientX - r.left) * canvas.width / r.width - M.l,
			y: (ev.clientY - r.top) * canvas.height / r.height - M.t
		};
	}

	/** Zoom med faktor f omkring et punkt i plotområdet (eller midten) */
	function zoomAt(f, p) {
		p = p || { x: PW / 2, y: PH / 2 };
		var before = plotToSky(p.x, p.y);
		var nz = Math.max(1, Math.min(MAX_ZOOM, view.z * f));
		if (nz === view.z) {
			return;
		}
		view.z = nz;
		var s = spans(view);
		view.ra = before.ra + p.x / PW * s.ra - s.ra / 2;
		view.dec = before.dec + p.y / PH * s.dec - s.dec / 2;
		clampView(view);
		schedule();
	}

	function resetView() {
		view = { ra: 180, dec: 0, z: 1 };
		// Indstillingerne tilbage til standard (de samme som himmelkortets)
		['astronetAtlasConst', 'astronetAtlasBorders', 'astronetAtlasStars', 'astronetAtlasMilkyWay',
			'astronetAtlasConstLang', 'astronetAtlasHeatLayer', 'astronetAtlasFrames'].forEach(function (k) {
			try { window.localStorage.removeItem(k); } catch (e) { /* ignoreres */ }
		});
		['atlas-const-toggle', 'atlas-borders-toggle', 'atlas-stars-toggle', 'atlas-mw-toggle'].forEach(function (id) {
			var b = document.getElementById(id);
			if (b) { b.setAttribute('aria-pressed', 'false'); }
		});
		var sel = document.getElementById('atlas-const-lang');
		if (sel) { sel.value = cfg.lang || 'en'; }
		var search = document.getElementById('atlas-search'), msg = document.getElementById('atlas-search-msg');
		if (search) { search.value = ''; }
		if (msg) { msg.textContent = ''; }
		var users = document.getElementById('atlas-users');
		if (users && users.value) {
			users.value = '';
			applyFilter();
			return;
		}
		schedule(0);
	}

	canvas.addEventListener('wheel', function (ev) {
		ev.preventDefault();
		var p = canvasPoint(ev);
		if (p.x < 0 || p.y < 0 || p.x > PW || p.y > PH) {
			return;
		}
		zoomAt(ev.deltaY < 0 ? 1.25 : 0.8, p);
	}, { passive: false });

	var tip = document.getElementById('atlas-heat-tip');
	var wrap = document.getElementById('atlas-heat-wrap');
	var drag = null;
	var pointers = {};            // aktive fingre/mus: id -> {x, y}
	var pinch = null;
	var gesture = false;          // et knib i gang: intet klik, før alle fingre er løftet

	function pinchState() {
		var ids = Object.keys(pointers);
		var a = pointers[ids[0]], b = pointers[ids[1]];
		var r = canvas.getBoundingClientRect();
		return {
			dist: Math.hypot(a.x - b.x, a.y - b.y),
			mid: {
				x: ((a.x + b.x) / 2 - r.left) * canvas.width / r.width - M.l,
				y: ((a.y + b.y) / 2 - r.top) * canvas.height / r.height - M.t
			}
		};
	}

	canvas.addEventListener('pointerdown', function (ev) {
		pointers[ev.pointerId] = { x: ev.clientX, y: ev.clientY };
		canvas.setPointerCapture(ev.pointerId);
		if (Object.keys(pointers).length >= 2) {
			pinch = pinchState();
			gesture = true;                         // et knib er aldrig et klik
			drag = null;
			return;
		}
		drag = { x: ev.clientX, y: ev.clientY, ra: view.ra, dec: view.dec, moved: false };
	});
	canvas.addEventListener('pointermove', function (ev) {
		if (pointers[ev.pointerId]) {
			pointers[ev.pointerId] = { x: ev.clientX, y: ev.clientY };
		}
		if (pinch && Object.keys(pointers).length === 2) {
			var now = pinchState();
			if (pinch.dist > 0 && now.dist > 0) {
				zoomAt(now.dist / pinch.dist, now.mid);
			}
			pinch = now;
			return;
		}
		if (!drag) {
			showTip(ev);
			return;
		}
		var r = canvas.getBoundingClientRect();
		var dx = (ev.clientX - drag.x) * canvas.width / r.width;
		var dy = (ev.clientY - drag.y) * canvas.height / r.height;
		if (Math.abs(dx) + Math.abs(dy) > 4 * U) {
			drag.moved = true;
			canvas.classList.add('atlas-heat-dragging');
			tip.style.display = 'none';
		}
		if (drag.moved) {
			var sp = spans(view);
			view.ra = drag.ra + dx / PW * sp.ra;
			view.dec = drag.dec + dy / PH * sp.dec;
			clampView(view);
			schedule(150);
		}
	});
	function pointerEnd(ev, cancelled) {
		delete pointers[ev.pointerId];
		var left = Object.keys(pointers).length;
		if (left < 2) {
			pinch = null;
		}
		if (gesture) {
			drag = null;
			canvas.classList.remove('atlas-heat-dragging');
			if (left === 0) {
				gesture = false;
			}
			return;
		}
		var wasDrag = drag && drag.moved;
		drag = null;
		canvas.classList.remove('atlas-heat-dragging');
		if (!wasDrag && !cancelled) {
			openOnMap(ev);
		}
	}
	canvas.addEventListener('pointerup', function (ev) { pointerEnd(ev, false); });
	canvas.addEventListener('pointercancel', function (ev) { pointerEnd(ev, true); });

	// Ny størrelse (fx mobil drejet): tegn i den nye opløsning
	var resizeTimer = null;
	window.addEventListener('resize', function () {
		clearTimeout(resizeTimer);
		resizeTimer = setTimeout(function () {
			layout();
			if (data) {
				draw();
			}
		}, 200);
	});

	function bindButton(id, fn) {
		var b = document.getElementById(id);
		if (b) {
			b.addEventListener('click', fn);
		}
	}
	bindButton('atlas-heat-in', function () { zoomAt(1.6); });
	bindButton('atlas-heat-out', function () { zoomAt(1 / 1.6); });
	bindButton('atlas-heat-reset', resetView);

	// ------------------------------------------------------------ værktøjstip og klik

	function hms(ra) {
		var h = ra / 15, hh = Math.floor(h), mm = Math.round((h - hh) * 60);
		if (mm === 60) { hh = (hh + 1) % 24; mm = 0; }
		return hh + 'h ' + (mm < 10 ? '0' : '') + mm + 'm';
	}

	function nearestObject(ra, dec) {
		var best = null, bestD = Math.max(0.3, 1.5 / view.z);
		objects.forEach(function (o) {
			var dra = ((((ra - o.ra) % 360) + 540) % 360 - 180) * Math.cos(dec * RAD);
			var dd = Math.sqrt(dra * dra + (dec - o.dec) * (dec - o.dec));
			if (dd < bestD && o.main > 0) { best = o; bestD = dd; }
		});
		return best;
	}

	function countAt(s) {
		if (!rendered) {
			return 0;
		}
		var q = toAcc(edges(rendered.view), s.ra, s.dec);
		var ax = Math.floor(q[0]), ay = Math.floor(q[1]);
		if (ax < 0 || ay < 0 || ax >= AW || ay >= AH) {
			return 0;
		}
		return rendered.counts[ay * AW + ax];
	}

	function showTip(ev) {
		var p = canvasPoint(ev);
		if (!data || p.x < 0 || p.y < 0 || p.x > PW || p.y > PH) {
			tip.style.display = 'none';
			return;
		}
		var s = plotToSky(p.x, p.y);
		var n = countAt(s);
		var obj = nearestObject(s.ra, s.dec);
		tip.textContent = 'RA ' + hms(s.ra) + ' · Dec ' + (s.dec >= 0 ? '+' : '−') + Math.abs(s.dec).toFixed(view.z > 4 ? 1 : 0) + '° · ' +
			fmt(t('HEAT_COUNT'), n) + (obj ? ' · ' + obj.name : '') + (n ? ' — ' + t('HEAT_CLICK') : '');
		tip.style.display = 'block';
		var wr = wrap.getBoundingClientRect();
		var left = ev.clientX - wr.left + 14;
		if (left + tip.offsetWidth > wr.width - 4) {
			left = ev.clientX - wr.left - tip.offsetWidth - 14;
		}
		tip.style.left = left + 'px';
		tip.style.top = (ev.clientY - wr.top + 14) + 'px';
	}
	canvas.addEventListener('mouseleave', function () { tip.style.display = 'none'; });

	function openOnMap(ev) {
		var p = canvasPoint(ev);
		if (p.x < 0 || p.y < 0 || p.x > PW || p.y > PH) {
			return;
		}
		var s = plotToSky(p.x, p.y);
		var obj = nearestObject(s.ra, s.dec);
		var fov = obj ? 3 : Math.max(2, Math.min(30, 15 / Math.sqrt(view.z)));
		var sep = cfg.mapUrl.indexOf('?') >= 0 ? '&' : '?';
		window.location.href = cfg.mapUrl + sep + 'ra=' + (obj ? obj.ra : s.ra).toFixed(3) +
			'&dec=' + (obj ? obj.dec : s.dec).toFixed(3) + '&fov=' + fov.toFixed(1);
	}

	// ------------------------------------------------------------ fotograf-filter og søgning

	function parseUsers(str) {
		return String(str || '').split(',').map(function (x) { return x.trim().toLowerCase(); }).filter(Boolean);
	}

	function applyFilter() {
		var input = document.getElementById('atlas-users');
		var terms = parseUsers(input ? input.value : '');
		var imgs = !terms.length ? allData.images : allData.images.filter(function (img) {
			var u = String(img.user || '').toLowerCase();
			return terms.some(function (term) { return u.indexOf(term) >= 0; });
		});
		data = { images: imgs, objects: allData.objects };
		var msg = document.getElementById('atlas-filter-msg');
		if (msg) {
			msg.textContent = terms.length ? fmt(t('FILTER_SHOWING'), imgs.length, allData.images.length) : '';
		}
		draw();
		legend();
	}

	function slugOf(str) {
		return String(str || '').toLowerCase().replace(/[^a-z0-9]/g, '');
	}

	function setupTools() {
		var input = document.getElementById('atlas-users');
		if (input) {
			var q = new URLSearchParams(window.location.search);
			if (q.has('users')) {
				input.value = q.get('users');
			}
			var list = document.getElementById('atlas-users-list'), names = {};
			allData.images.forEach(function (img) { names[img.user] = true; });
			Object.keys(names).sort(function (a, b) { return a.localeCompare(b); }).forEach(function (n) {
				var o = document.createElement('option');
				o.value = n;
				if (list) { list.appendChild(o); }
			});
			var timer = null;
			input.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(applyFilter, 350);
			});
		}
		var form = document.getElementById('atlas-search-form');
		var search = document.getElementById('atlas-search');
		var msg = document.getElementById('atlas-search-msg');
		var olist = document.getElementById('atlas-objects-list');
		if (olist) {
			allData.objects.slice().sort(function (a, b) { return b.n - a.n; }).forEach(function (o) {
				var opt = document.createElement('option');
				opt.value = o.name;
				olist.appendChild(opt);
			});
		}
		if (form && search) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				var slug = slugOf(search.value), hit = null;
				allData.objects.forEach(function (o) {
					if (!hit && (o.slug === slug || slugOf(o.name) === slug)) { hit = o; }
				});
				if (!slug) {
					msg.textContent = t('SEARCH_EMPTY');
				} else if (hit) {
					view = clampView({ ra: hit.ra, dec: hit.dec, z: 12 });
					schedule(0);
					msg.innerHTML = fmt(t('SEARCH_FOUND').replace(/[&<>]/g, ''), '<a href="' +
						cfg.objectUrl.replace('slugx', encodeURIComponent(hit.slug)) + '">' + hit.name.replace(/[&<>"]/g, '') + '</a>', hit.n);
				} else {
					msg.textContent = fmt(t('SEARCH_UNKNOWN'), search.value);
				}
			});
		}
	}

	// ------------------------------------------------------------ farveskala og start

	function legend() {
		var leg = document.getElementById('atlas-heat-legend');
		if (leg) {
			var lctx = leg.getContext('2d');
			for (var k = 0; k < leg.width; k++) {
				var cc = colourFor(1 + (globalMax - 1) * k / (leg.width - 1));
				lctx.fillStyle = 'rgb(' + Math.round(cc[0]) + ',' + Math.round(cc[1]) + ',' + Math.round(cc[2]) + ')';
				lctx.fillRect(k, 0, 1, leg.height);
			}
		}
		var maxEl = document.getElementById('atlas-heat-max');
		if (maxEl) {
			maxEl.textContent = fmt(t('HEAT_LEGEND'), globalMax);
		}
		var stats = document.getElementById('atlas-heat-stats');
		if (stats) {
			var users = {};
			data.images.forEach(function (im) { users[im.uid] = true; });
			var mains = {};
			data.images.forEach(function (im) { if (im.mainSlug) { mains[im.mainSlug] = true; } });
			stats.textContent = fmt(t('STATS_JS'), data.images.length, Object.keys(mains).length, Object.keys(users).length);
		}
	}

	fetch(cfg.url, { credentials: 'same-origin' })
		.then(function (r) {
			if (!r.ok) {
				throw new Error('HTTP ' + r.status);
			}
			return r.json();
		})
		.then(function (d) {
			allData = d;
			objects = d.objects || [];
			allData.images.forEach(prepare);
			setupTools();
			applyFilter();
			setupSkyButtons();
		})
		.catch(function (err) {
			ctx.fillStyle = '#ccc';
			ctx.font = '20px sans-serif';
			ctx.fillText(t('LOAD_ERROR'), 40, 60);
			if (window.console) {
				console.error('Astronet Atlas heatmap:', err);
			}
		});
})();
