/* Partage de la modale LaVache sous forme d'image (PNG), fidèle à la modale.
   Mobile : feuille de partage du téléphone (WhatsApp, Messages, ...).
   Ordinateur : l'image est téléchargée. */
(function () {
  var SANS = 'system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif';
  var VERD = 'Verdana, Geneva, sans-serif';
  var S = 4;            // résolution x4 : image nette
  var CW = 305;         // largeur de la modale (px CSS)
  var M = 14;           // marge autour de la carte
  var W = CW + M * 2;

  function rr(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function loadLogo() {
    return new Promise(function (res) {
      var img = new Image();
      img.onload = function () { res(img); };
      img.onerror = function () { res(null); };
      img.src = 'vache.png';
    });
  }

  // Petites capitales (comme font-variant: small-caps + lowercase de la modale)
  function scWidth(ctx, text, size, sp) {
    var w = 0;
    for (var i = 0; i < text.length; i++) {
      var ch = text[i], low = ch !== ch.toUpperCase();
      ctx.font = '600 ' + (low ? size * 0.8 : size) + 'px ' + SANS;
      w += ctx.measureText(low ? ch.toUpperCase() : ch).width + sp;
    }
    return w;
  }
  function scDraw(ctx, text, x, y, size, sp) {
    for (var i = 0; i < text.length; i++) {
      var ch = text[i], low = ch !== ch.toUpperCase();
      ctx.font = '600 ' + (low ? size * 0.8 : size) + 'px ' + SANS;
      var t = low ? ch.toUpperCase() : ch;
      ctx.fillText(t, x, y);
      x += ctx.measureText(t).width + sp;
    }
  }
  function scLines(ctx, text, size, sp, maxW) {
    var words = String(text || '').split(/\s+/).filter(Boolean), lines = [], line = '';
    words.forEach(function (w) {
      var t = line ? line + ' ' + w : w;
      if (scWidth(ctx, t, size, sp) > maxW && line) { lines.push(line); line = w; } else { line = t; }
    });
    if (line) lines.push(line);
    return lines;
  }
  function txtLines(ctx, text, maxW) {
    var words = String(text || '').split(/\s+/).filter(Boolean), lines = [], line = '';
    words.forEach(function (w) {
      var t = line ? line + ' ' + w : w;
      if (ctx.measureText(t).width > maxW && line) { lines.push(line); line = w; } else { line = t; }
    });
    if (line) lines.push(line);
    return lines;
  }

  // Icônes (traits) centrées sur (cx, cy)
  function iconShare(ctx, cx, cy) {
    var a = [cx + 5, cy - 6], b = [cx - 5, cy], c = [cx + 5, cy + 6];
    ctx.lineWidth = 1.3; ctx.strokeStyle = '#212529';
    ctx.beginPath(); ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]); ctx.lineTo(c[0], c[1]); ctx.stroke();
    [a, b, c].forEach(function (p) {
      ctx.beginPath(); ctx.arc(p[0], p[1], 2.4, 0, 7); ctx.fillStyle = '#f1f3f5'; ctx.fill(); ctx.stroke();
    });
  }
  function iconPhone(ctx, cx, cy) {
    ctx.save(); ctx.translate(cx, cy + 0.5); ctx.rotate(Math.PI / 4);
    ctx.strokeStyle = '#212529'; ctx.fillStyle = '#212529'; ctx.lineWidth = 3; ctx.lineCap = 'round';
    ctx.beginPath(); ctx.arc(0, -4, 8.5, 0.2 * Math.PI, 0.8 * Math.PI); ctx.stroke();
    rr(ctx, -10.3, -5.5, 5.4, 7.5, 1.6); ctx.fill();
    rr(ctx, 4.9, -5.5, 5.4, 7.5, 1.6); ctx.fill();
    ctx.restore();
  }
  function iconMail(ctx, cx, cy) {
    ctx.lineWidth = 1.3; ctx.strokeStyle = '#212529'; ctx.lineJoin = 'round';
    rr(ctx, cx - 7.5, cy - 5, 15, 10, 1.5); ctx.stroke();
    ctx.beginPath(); ctx.moveTo(cx - 7.5, cy - 4.5); ctx.lineTo(cx, cy + 1); ctx.lineTo(cx + 7.5, cy - 4.5); ctx.stroke();
  }

  // Dessine la modale. Retourne la hauteur totale (px CSS). fond=false : simple mesure.
  function modale(ctx, d, logo, fond, hauteur) {
    var cx = W / 2, x0 = M, y = M;
    if (fond) {
      ctx.fillStyle = '#e9ecef'; ctx.fillRect(0, 0, W, hauteur);
      ctx.save();
      ctx.shadowColor = 'rgba(0,0,0,0.24)'; ctx.shadowBlur = 14; ctx.shadowOffsetY = 4;
      ctx.fillStyle = '#ffffff'; rr(ctx, x0, y, CW, hauteur - M * 2, 15); ctx.fill();
      ctx.restore();
    }
    ctx.textAlign = 'center'; ctx.textBaseline = 'alphabetic';
    var inner = CW - 30;

    // Date et heure
    y += 25;
    ctx.fillStyle = '#495057'; ctx.font = '600 11.5px ' + SANS;
    ctx.fillText(d.date || '', cx, y);

    // Hôtel (petites capitales) + étoiles
    y += 12;
    var sz = 15.4, sp = 0.46;
    var lines = scLines(ctx, d.hotel, sz, sp, inner - 6);
    var stars = d.etoiles > 0 ? '★'.repeat(d.etoiles) : '';
    lines.forEach(function (l, i) {
      y += 21;
      var w = scWidth(ctx, l, sz, sp), last = (i === lines.length - 1), sw = 0;
      if (last && stars) { ctx.font = '400 11.5px ' + SANS; sw = ctx.measureText(stars).width + 5; }
      var sx = cx - (w + sw) / 2;
      ctx.textAlign = 'left'; ctx.fillStyle = '#000'; scDraw(ctx, l, sx, y, sz, sp);
      if (last && stars) { ctx.fillStyle = '#ffc107'; ctx.font = '400 11.5px ' + SANS; ctx.fillText(stars, sx + w + 5, y); }
    });
    ctx.textAlign = 'center';

    // Adresse
    ctx.font = '400 11.7px ' + SANS; ctx.fillStyle = '#495057';
    txtLines(ctx, d.addr, inner).forEach(function (l) { y += 16; ctx.fillText(l, cx, y); });
    y += 10;

    if (d.type || d.price) {
      // Encadré chambre / prix / Réserver
      var bx = x0 + 15, bw = CW - 30, bh = d.info ? 58 : 40;
      if (fond) { ctx.strokeStyle = '#f1aeb5'; ctx.lineWidth = 1; rr(ctx, bx + 0.5, y + 0.5, bw - 1, bh - 1, 7); ctx.stroke(); }
      var ly = y + 24;
      ctx.font = '400 14px ' + VERD;
      var t1 = d.type || '', t2 = d.price || '', t3 = 'Réserver', gap = 11, tri = 13;
      var w1 = ctx.measureText(t1).width, w2 = ctx.measureText(t2).width, w3 = ctx.measureText(t3).width;
      var tot = w1 + gap + w2 + gap + w3 + 5 + tri, px = cx - tot / 2;
      ctx.textAlign = 'left';
      ctx.fillStyle = '#dc3545'; ctx.fillText(t1, px, ly); px += w1 + gap;
      ctx.fillText(t2, px, ly); px += w2 + gap;
      ctx.fillStyle = '#198754'; ctx.fillText(t3, px, ly); px += w3 + 5;
      ctx.beginPath(); ctx.moveTo(px, ly - 10); ctx.lineTo(px + 9, ly - 5); ctx.lineTo(px, ly); ctx.closePath(); ctx.fill();
      ctx.textAlign = 'center';
      if (d.info) { ctx.font = '400 10.9px ' + SANS; ctx.fillStyle = '#6c757d'; ctx.fillText(d.info, cx, y + 47); }
      y += bh;
    } else {
      // Fiche hôtel : cadre avec « Réserver en direct ▶ »
      var bx2 = x0 + 15, bw2 = CW - 30, bh2 = 40;
      if (fond) { ctx.strokeStyle = '#f1aeb5'; ctx.lineWidth = 1; rr(ctx, bx2 + 0.5, y + 0.5, bw2 - 1, bh2 - 1, 7); ctx.stroke(); }
      ctx.font = '400 14px ' + VERD;
      var tx = 'Réserver en direct', tw2 = ctx.measureText(tx).width, tot2 = tw2 + 5 + 13, p2 = cx - tot2 / 2, ly2 = y + 25;
      if (fond) {
        ctx.setLineDash([3, 3]); ctx.strokeStyle = '#ced4da'; ctx.fillStyle = '#f8f9fa';
        rr(ctx, p2 - 7, ly2 - 15, tot2 + 14, 22, 6); ctx.fill(); ctx.stroke(); ctx.setLineDash([]);
      }
      ctx.textAlign = 'left'; ctx.fillStyle = '#146c43'; ctx.fillText(tx, p2, ly2); p2 += tw2 + 5;
      ctx.beginPath(); ctx.moveTo(p2, ly2 - 10); ctx.lineTo(p2 + 9, ly2 - 5); ctx.lineTo(p2, ly2); ctx.closePath(); ctx.fill();
      ctx.textAlign = 'center';
      y += bh2;
    }

    // Logo + icônes
    y += 18;
    var iy = y + 17, bx0 = cx - (30 + 9 + 34 * 3 + 9 * 2) / 2;
    if (logo) ctx.drawImage(logo, bx0, iy - 15, 30, 30);
    var ix = bx0 + 30 + 9;
    [[iconShare, true], [iconPhone, !!d.tel], [iconMail, !!d.mail]].forEach(function (it) {
      ctx.save(); ctx.globalAlpha = it[1] ? 1 : 0.35;
      ctx.fillStyle = '#f1f3f5'; rr(ctx, ix, iy - 17, 34, 34, 9); ctx.fill();
      ctx.strokeStyle = '#dee2e6'; ctx.lineWidth = 1; rr(ctx, ix + 0.5, iy - 16.5, 33, 33, 9); ctx.stroke();
      it[0](ctx, ix + 17, iy);
      ctx.restore(); ix += 34 + 9;
    });
    y += 34 + 14;

    // Code promo
    if (d.code || d.codeLibre) {
      ctx.font = '400 11.7px ' + SANS;
      var t = d.code ? 'Code promo : ' + d.code : d.codeLibre, tw = ctx.measureText(t).width + 16;
      if (fond) { ctx.fillStyle = '#f8f9fa'; rr(ctx, cx - tw / 2, y, tw, 22, 7); ctx.fill(); }
      ctx.fillStyle = '#111'; ctx.fillText(t, cx, y + 15);
      y += 22;
    }

    return y + 14 + M;
  }

  function dessiner(d, logo) {
    var mesure = document.createElement('canvas');
    mesure.width = W; mesure.height = 10;
    var H = Math.ceil(modale(mesure.getContext('2d'), d, logo, false, 0));
    var c = document.createElement('canvas');
    c.width = W * S; c.height = H * S;
    var ctx = c.getContext('2d');
    ctx.scale(S, S);
    ctx.imageSmoothingQuality = 'high';
    modale(ctx, d, logo, true, H);
    return c;
  }

  window.lavacheDateHeure = function () {
    var n = new Date();
    var j = n.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
    return j.charAt(0).toUpperCase() + j.slice(1) + ' | ' + n.toLocaleTimeString('fr-FR', { hour12: false });
  };

  window.lavachePartagerImage = function (d) {
    d.date = d.date || window.lavacheDateHeure();
    // Copie le lien dans le presse-papiers (à coller en légende si l'application ignore le texte)
    try { if (d.url && navigator.clipboard) { navigator.clipboard.writeText(d.url).catch(function () {}); } } catch (e) {}
    return loadLogo().then(function (logo) {
      var canvas = dessiner(d, logo);
      return new Promise(function (res) { canvas.toBlob(res, 'image/png'); });
    }).then(function (blob) {
      if (!blob) return;
      var file = new File([blob], 'lavache-offre.png', { type: 'image/png' });
      if (navigator.canShare && navigator.canShare({ files: [file] })) {
        return navigator.share({ files: [file], title: 'LaVache', text: d.hotel + (d.url ? '\n' + d.url : '') }).catch(function () {});
      }
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob); a.download = 'lavache-offre.png';
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000);
    });
  };
})();