'use strict';

// apiFetch(), showBanner(), hideBanner(), escapeHtml() come from /app.js

function money(n) {
  return Number(n).toFixed(2);
}

// Product names come from the catalog contract (M2). If M2 is down we
// fall back to "Product #id" instead of crashing.
async function loadProductNames() {
  const names = {};
  const res = await apiFetch('/api/catalog/products');
  if (res && res.ok) {
    const body = await res.json();
    (body.data || []).forEach((p) => { names[p.id] = p.name; });
  }
  return names;
}

async function loadCart() {
  hideBanner();
  const box = document.getElementById('cart-items');
  const totalEl = document.getElementById('cart-total');

  const [cartRes, names] = await Promise.all([apiFetch('/api/cart'), loadProductNames()]);

  if (!cartRes) {
    box.textContent = 'The cart is unavailable right now.';
    return;
  }
  if (cartRes.status === 401) {
    box.textContent = 'Please log in to see your cart.';
    totalEl.textContent = money(0);
    return;
  }
  if (!cartRes.ok) {
    box.textContent = 'Could not load the cart.';
    return;
  }

  const body = await cartRes.json();
  const lines = body.data || [];
  totalEl.textContent = money(body.total || 0);

  if (lines.length === 0) {
    box.textContent = 'Your cart is empty.';
    return;
  }

  box.innerHTML =
    '<table><thead><tr><th>Product</th><th>Price</th><th>Qty</th><th>Subtotal</th><th></th></tr></thead><tbody>' +
    lines.map((l) => {
      const name = names[l.product_id] || ('Product #' + l.product_id);
      return `<tr data-id="${l.id}">
        <td>${escapeHtml(name)}</td>
        <td>${money(l.unit_price)}</td>
        <td><input type="number" min="1" step="1" value="${l.qty}" class="qty-input"></td>
        <td>${money(l.subtotal)}</td>
        <td>
          <button type="button" class="update-btn">Update</button>
          <button type="button" class="remove-btn">Remove</button>
        </td>
      </tr>`;
    }).join('') +
    '</tbody></table>';
}

async function updateQty(id, qty) {
  const res = await apiFetch('/api/cart/' + id, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ qty: qty }),
  });
  if (!res) return;
  if (res.status === 422) {
    showBanner('Quantity must be 1 or more.');
    return;
  }
  loadCart(); // reload on success, and on 404 (line no longer exists)
}

async function removeLine(id) {
  const res = await apiFetch('/api/cart/' + id, { method: 'DELETE' });
  if (!res) return;
  loadCart();
}

// One listener for all buttons (event delegation)
document.addEventListener('click', (e) => {
  const row = e.target.closest('tr[data-id]');
  if (!row) return;
  const id = Number(row.dataset.id);

  if (e.target.classList.contains('update-btn')) {
    const qty = Number(row.querySelector('.qty-input').value);
    updateQty(id, qty);
  } else if (e.target.classList.contains('remove-btn')) {
    removeLine(id);
  }
});

document.addEventListener('DOMContentLoaded', loadCart);