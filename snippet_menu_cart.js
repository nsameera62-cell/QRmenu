<script>
(function(){
  const businessId = <?php echo json_encode((int)$businessId); ?>;
  const storageKey = 'qr_cart_' + businessId;

  function loadCart(){
    try { return JSON.parse(localStorage.getItem(storageKey) || '[]'); }
    catch(e){ return []; }
  }
  function saveCart(cart){ localStorage.setItem(storageKey, JSON.stringify(cart)); }

  function addToCart(itemId, name, priceCents, qty){
    const cart = loadCart();
    const existing = cart.find(i=>i.item_id==itemId);
    if(existing){ existing.qty = Math.max(1, existing.qty + qty); }
    else cart.push({ item_id:itemId, name:name, qty: qty, price_cents: priceCents });
    saveCart(cart);
    renderCart();
  }

  function updateQty(itemId, qty){
    const cart = loadCart();
    const it = cart.find(i=>i.item_id==itemId);
    if(it){ it.qty = Math.max(0, qty); if(it.qty===0) { const idx=cart.indexOf(it); cart.splice(idx,1); } saveCart(cart); renderCart(); }
  }

  function clearCart(){ localStorage.removeItem(storageKey); renderCart(); }

  // Floating cart DOM
  function createCartDom(){
    if(document.getElementById('floatingCart')) return;
    const html = document.createElement('div');
    html.id = 'floatingCart';
    html.style = "position:fixed;right:18px;bottom:18px;width:320px;max-height:70vh;overflow:auto;background:#fff;border-radius:12px;box-shadow:0 12px 40px rgba(2,6,23,0.18);z-index:9999;padding:12px;font-family:var(--font-family);";
    html.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <strong>Cart</strong>
        <button id="cartClearBtn" style="background:transparent;border:none;cursor:pointer;color:#666">Clear</button>
      </div>
      <div id="cartItems"></div>
      <div id="cartFooter" style="margin-top:8px;display:none">
        <div style="margin-bottom:8px">
          <label><input type="radio" name="order_mode" value="table" checked> Table</label>
          <label style="margin-left:10px"><input type="radio" name="order_mode" value="takeaway"> Takeaway</label>
        </div>
        <div id="tableSelectWrap" style="margin-bottom:8px"></div>
        <div id="takeawayWrap" style="display:none;margin-bottom:8px">
          <input id="takeawayName" placeholder="Name" style="width:100%;padding:8px;margin-bottom:6px;border-radius:6px;border:1px solid #eee" />
          <input id="takeawayMobile" placeholder="Mobile" style="width:100%;padding:8px;border-radius:6px;border:1px solid #eee" />
        </div>
        <button id="checkoutBtn" style="width:100%;padding:10px;border-radius:8px;border:none;background:var(--primary);color:#fff;font-weight:700">Checkout</button>
      </div>
    `;
    document.body.appendChild(html);

    document.getElementById('cartClearBtn').addEventListener('click', ()=>{ clearCart(); });
    document.querySelectorAll('input[name="order_mode"]').forEach(r=>{
      r.addEventListener('change', ()=>{ toggleOrderMode(); });
    });
    document.getElementById('checkoutBtn').addEventListener('click', submitOrder);
    // populate tables list
    fetch('/api/tables.php?business=' + businessId).then(r=>r.json()).then(data=>{
      const wrap = document.getElementById('tableSelectWrap');
      const select = document.createElement('select');
      select.id = 'tableSelect';
      select.style = 'width:100%;padding:8px;border-radius:6px;border:1px solid #eee';
      const emptyOpt = document.createElement('option'); emptyOpt.value=''; emptyOpt.textContent='Select Table'; select.appendChild(emptyOpt);
      data.forEach(t=>{
        const o = document.createElement('option'); o.value = t.id; o.textContent = t.table_number; select.appendChild(o);
      });
      wrap.appendChild(select);

      // if URL has &table=ID, preselect
      const params = new URLSearchParams(window.location.search);
      if(params.get('table')) {
        const tid = params.get('table');
        const opt = Array.from(select.options).find(o=>o.value===tid);
        if(opt) { select.value = tid; document.querySelector('input[name="order_mode"][value="table"]').checked = true; toggleOrderMode(); }
      }
    });
  }

  function toggleOrderMode(){
    const mode = document.querySelector('input[name="order_mode"]:checked').value;
    document.getElementById('tableSelectWrap').style.display = (mode==='table' ? 'block' : 'none');
    document.getElementById('takeawayWrap').style.display = (mode==='takeaway' ? 'block' : 'none');
    document.getElementById('cartFooter').style.display = loadCart().length ? 'block' : 'none';
  }

  function renderCart(){
    createCartDom();
    const itemsEl = document.getElementById('cartItems');
    const cart = loadCart();
    itemsEl.innerHTML = '';
    if(cart.length===0){ itemsEl.innerHTML = '<div style="color:#666;padding:12px;text-align:center">Cart is empty</div>'; document.getElementById('cartFooter').style.display='none'; return; }
    cart.forEach(it=>{
      const row = document.createElement('div');
      row.style = 'display:flex;align-items:center;gap:8px;margin-bottom:8px';
      row.innerHTML = `
        <div style="flex:1">
          <div style="font-weight:700">${escapeHtml(it.name)}</div>
          <div style="color:#666;font-size:0.9rem">Rs. ${(it.price_cents/100).toFixed(2)} x ${it.qty}</div>
        </div>
        <div style="display:flex;gap:6px;align-items:center">
          <button data-id="${it.item_id}" class="qty-dec" style="width:28px;height:28px;border-radius:6px;border:1px solid #eee;background:#fff">-</button>
          <div style="min-width:24px;text-align:center">${it.qty}</div>
          <button data-id="${it.item_id}" class="qty-inc" style="width:28px;height:28px;border-radius:6px;border:1px solid #eee;background:#fff">+</button>
        </div>
      `;
      itemsEl.appendChild(row);
    });
    document.querySelectorAll('.qty-inc').forEach(b=> b.addEventListener('click', ()=>{ updateQty(b.getAttribute('data-id'), loadCart().find(i=>i.item_id==b.getAttribute('data-id')).qty + 1); }));
    document.querySelectorAll('.qty-dec').forEach(b=> b.addEventListener('click', ()=>{ const id=b.getAttribute('data-id'); const cur = loadCart().find(i=>i.item_id==id).qty; updateQty(id, cur-1); }));

    document.getElementById('cartFooter').style.display = 'block';
  }

  function submitOrder(){
    const cart = loadCart();
    if(!cart.length) return alert('Cart empty');
    const mode = document.querySelector('input[name="order_mode"]:checked').value;
    let table_id = null;
    let takeaway_name = '';
    let takeaway_mobile = '';
    if(mode === 'table') {
      table_id = document.getElementById('tableSelect').value || null;
      if(!table_id) return alert('Select a table');
    } else {
      takeaway_name = document.getElementById('takeawayName').value.trim();
      takeaway_mobile = document.getElementById('takeawayMobile').value.trim();
      if(!takeaway_name || !takeaway_mobile) return alert('Enter name and mobile for takeaway');
    }

    // prepare items with price in cents
    const payload = {
      business_id: businessId,
      table_id: table_id,
      takeaway_name: takeaway_name,
      takeaway_mobile: takeaway_mobile,
      cart: cart.map(i=>({ item_id: i.item_id, qty: i.qty, price_cents: i.price_cents }))
    };

    fetch('/api/orders.php', {
      method:'POST',
      headers:{ 'Content-Type':'application/json' },
      body: JSON.stringify(payload)
    }).then(r=>r.json()).then(res=>{
      if(res && res.success){
        clearCart();
        alert('Order placed. Reference: ' + res.order_id);
      } else {
        alert('Failed to place order');
      }
    }).catch(()=> alert('Network error'));
  }

  // helpers
  function escapeHtml(s){ return (s+'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

  // wire existing "Order Now" buttons (we removed modal in original, wire them to add to cart)
  document.addEventListener('DOMContentLoaded', function(){
    // add cart UI
    createCartDom();
    renderCart();

    document.querySelectorAll('.open-order').forEach(btn=>{
      btn.addEventListener('click', function(e){
        const id = this.getAttribute('data-item-id');
        const name = this.getAttribute('data-item-name') || this.closest('.menu-item').querySelector('.item-name').innerText;
        const priceText = this.getAttribute('data-item-price') || this.closest('.menu-item').querySelector('.item-price').innerText.replace(/[^\d\.]/g,'');
        const priceCents = Math.round(parseFloat(priceText || '0') * 100);
        addToCart(id, name, priceCents, 1);
      });
    });

    // if URL has table param, preselect handled when table data loaded earlier
  });
})();
</script>