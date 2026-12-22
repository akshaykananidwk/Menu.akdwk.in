/**
 * AKBill — thermal bill printing (58 / 80 mm) for the POS and Orders pages.
 * Fetches api/pos.php?action=bill&id=… (GST split, FSSAI, discount, NC,
 * delivery charge, round-off, split payments, UPI QR) and prints it through
 * a hidden iframe, the same way as AKKot (silent with Chrome --kiosk-printing).
 */
(function (w) {
  'use strict';
  function esc(s) { return (s == null ? '' : String(s)).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function n2(v) { return (Math.round((+v || 0) * 100) / 100).toFixed(2); }
  var PAY = { cash: 'Cash', upi: 'UPI', card: 'Card', bank: 'Bank', online: 'Online', khata: 'Khata (credit)', split: 'Split', nc: 'No charge' };

  var Bill = {
    base: (document.querySelector('meta[name="base-url"]') || {}).content || '',

    html: function (d) {
      var o = d.order, r = d.restaurant, m = o.meta || {}, cur = r.currency || '₹';
      var mm = r.width === '58' ? 58 : 80, fs = mm === 58 ? 11 : 12.5;
      var money = function (v) { return cur + n2(v); };
      var rows = (o.items || []).map(function (i) {
        var ad = ''; try { (JSON.parse(i.addons_json || '[]') || []).forEach(function (a) { ad += ' +' + esc(a.name); }); } catch (e) {}
        return '<tr><td>' + esc(i.item_name) + (i.variant_label ? ' (' + esc(i.variant_label) + ')' : '') + ad +
          (i.notes && /\[-[\d.]+%\]/.test(i.notes) ? ' <small>' + esc(i.notes.match(/\[-[\d.]+%\]/)[0]) + '</small>' : '') +
          '</td><td class="c">' + esc(i.qty) + '</td><td class="r">' + n2(i.price) + '</td><td class="r">' + n2(i.total) + '</td></tr>';
      }).join('');
      var half = (+o.tax || 0) / 2;
      var t = '<tr><td>Subtotal</td><td class="r">' + money(o.subtotal) + '</td></tr>';
      if (+o.tax > 0) {
        t += '<tr><td>CGST ' + esc(r.cgst) + '%</td><td class="r">' + money(half) + '</td></tr>' +
             '<tr><td>SGST ' + esc(r.sgst) + '%</td><td class="r">' + money(half) + '</td></tr>';
      }
      if (+o.service_charge > 0) t += '<tr><td>Service ' + esc(r.svc) + '%</td><td class="r">' + money(o.service_charge) + '</td></tr>';
      if (+m.delivery_charge > 0) t += '<tr><td>Delivery charge</td><td class="r">' + money(m.delivery_charge) + '</td></tr>';
      if (+o.discount > 0) {
        var why = m.nc ? 'Complimentary' : (o.coupon_code ? 'Discount (' + esc(o.coupon_code) + ')' : 'Discount');
        t += '<tr><td>' + why + '</td><td class="r">-' + money(o.discount) + '</td></tr>';
      }
      if (+m.round_off) t += '<tr><td>Round off</td><td class="r">' + (+m.round_off > 0 ? '+' : '-') + n2(Math.abs(+m.round_off)) + '</td></tr>';
      t += '<tr class="tot"><td>TOTAL</td><td class="r">' + money(o.total) + '</td></tr>';

      var pay = '';
      if (m.nc) pay = 'COMPLIMENTARY' + (m.nc_reason ? ' — ' + esc(m.nc_reason) : '');
      else if ((o.payments || []).length) pay = o.payments.map(function (p) { return esc(PAY[p.mode] || p.mode) + ' ' + money(p.amount); }).join(' + ');
      else if (o.payment_status === 'paid') pay = esc(PAY[o.payment_mode] || o.payment_mode) + ' — PAID';
      else pay = 'UNPAID';

      var when = new Date((o.created_at || '').replace(' ', 'T'));
      if (isNaN(when)) when = new Date();
      var where = o.table_no ? 'Table ' + esc(o.table_no) : esc(({ dinein: 'Dine-in', takeaway: 'Takeaway', delivery: 'Delivery' })[o.order_type] || o.order_type);
      var src = m.source && ['zomato', 'swiggy'].indexOf(m.source) >= 0 ? ' · ' + esc(m.source.toUpperCase()) + (o.payment_ref ? ' ' + esc(o.payment_ref) : '') : '';

      return '<!doctype html><html><head><meta charset="utf-8"><title>Bill ' + esc(o.order_no) + '</title><style>' +
        '@page{size:' + mm + 'mm auto;margin:0}*{box-sizing:border-box}' +
        'body{font-family:Arial,Helvetica,sans-serif;font-size:' + fs + 'px;width:' + (mm - 4) + 'mm;margin:0 auto;padding:3mm 1mm;color:#000}' +
        'h3{margin:0 0 2px;text-align:center;font-size:' + (fs + 4) + 'px}.c{text-align:center}.r{text-align:right}' +
        '.line{border-top:1px dashed #000;margin:5px 0}table{width:100%;border-collapse:collapse}td{vertical-align:top;padding:1px 0}' +
        'th{font-weight:700;text-align:left;border-bottom:1px dashed #000}th.r{text-align:right}th.c{text-align:center}' +
        'tr.tot td{font-weight:800;font-size:' + (fs + 3) + 'px;border-top:1px dashed #000;padding-top:3px}' +
        '.qr{text-align:center;margin-top:6px}.qr img{width:' + (mm === 58 ? 30 : 38) + 'mm;height:auto;image-rendering:pixelated}' +
        '</style></head><body>' +
        '<h3>' + esc(r.name) + '</h3>' +
        (r.address ? '<div class="c">' + esc(r.address) + '</div>' : '') +
        (r.mobile ? '<div class="c">Ph: ' + esc(r.mobile) + '</div>' : '') +
        (r.gst_no ? '<div class="c">GSTIN: ' + esc(r.gst_no) + '</div>' : '') +
        (r.fssai ? '<div class="c">FSSAI Lic. No: ' + esc(r.fssai) + '</div>' : '') +
        '<div class="line"></div>' +
        '<div class="c"><b>' + (o.payment_status === 'paid' || m.nc ? 'TAX INVOICE' : 'BILL') + '</b></div>' +
        '<div>Bill No: <b>' + esc(o.order_no) + '</b></div>' +
        '<div>' + when.toLocaleDateString('en-IN') + ' ' + when.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' }) + ' · ' + where + src + '</div>' +
        (o.customer_name ? '<div>Customer: ' + esc(o.customer_name) + (o.customer_mobile ? ' (' + esc(o.customer_mobile) + ')' : '') + '</div>' : '') +
        (m.address ? '<div>Address: ' + esc(m.address) + (m.landmark ? ', ' + esc(m.landmark) : '') + '</div>' : '') +
        '<div class="line"></div>' +
        '<table><tr><th>Item</th><th class="c">Qty</th><th class="r">Rate</th><th class="r">Amt</th></tr>' + rows + '</table>' +
        '<div class="line"></div><table>' + t + '</table><div class="line"></div>' +
        '<div class="c">Payment: ' + pay + '</div>' +
        (d.upi_qr ? '<div class="qr"><img src="' + d.upi_qr + '" alt="UPI"><div>Scan &amp; pay ' + money(o.total) + ' by any UPI app</div></div>' : '') +
        '<div class="line"></div><div class="c">' + esc(r.footer || 'Thank you! Visit again.') + '</div>' +
        '</body></html>';
    },

    /** Print an order's bill. onFail() is called when the bill API is not available (e.g. plan without POS). */
    print: function (orderId, onFail) {
      var self = this;
      fetch(this.base + '/api/pos.php?action=bill&id=' + encodeURIComponent(orderId), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || res.status !== 'success') { if (onFail) onFail(); else alert((res && res.message) || 'Could not load the bill.'); return; }
          self.printHtml(self.html(res.data));
        })
        .catch(function () { if (onFail) onFail(); });
    },

    printHtml: function (html) {
      var f = document.createElement('iframe');
      f.setAttribute('aria-hidden', 'true');
      f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
      document.body.appendChild(f);
      var doc = f.contentWindow.document;
      doc.open(); doc.write(html); doc.close();
      setTimeout(function () {
        try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) {}
        setTimeout(function () { if (f.parentNode) f.parentNode.removeChild(f); }, 2000);
      }, 400);
    }
  };
  w.AKBill = Bill;
})(window);
