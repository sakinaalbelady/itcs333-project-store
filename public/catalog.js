
'use strict';

document.addEventListener('DOMContentLoaded', () => {
  const searchInput = document.getElementById('search-input');
  const categoryFilter = document.getElementById('category-filter');
  const productList = document.getElementById('product-list');
  const banner = document.getElementById('error-banner');

  if (!searchInput || !categoryFilter || !productList) return;

  // Load categories into the dropdown.
  async function loadCategories() {
    try {
      const response = await fetch('/api/catalog/categories');
      if (!response.ok) throw new Error('Could not load categories');

      const result = await response.json();

      result.data.forEach((category) => {
        const option = document.createElement('option');
        option.value = category.id;
        option.textContent = category.name;
        categoryFilter.appendChild(option);
      });
    } catch (error) {
      if (banner) {
        banner.textContent = 'Could not load categories.';
        banner.style.display = 'block';
      }
    }
  }

  // Search and filter products.
  async function filterProducts() {
    const params = new URLSearchParams();

    if (searchInput.value.trim()) {
      params.set('q', searchInput.value.trim());
    }

    if (categoryFilter.value) {
      params.set('category_id', categoryFilter.value);
    }

    try {
      const response = await fetch(
        `/api/catalog/products?${params.toString()}`
      );

      if (!response.ok) throw new Error('Could not load products');

      const result = await response.json();
      productList.innerHTML = '';

      if (!result.data || result.data.length === 0) {
        productList.textContent = 'No products found.';
        return;
      }

      
result.data.forEach((product) => {
  const card = document.createElement('div');
  card.className = 'card';

  const images = {
    'Notebook': 'notebook.jpg',
    'Pen': 'pen.jpg',
    'USB Drive 32GB': 'usb.jpg',
    'Web Development Book': 'book.jpg',
    'Headphones': 'headphones.jpg'
  };

  const image = document.createElement('img');
  image.className = 'product-image';
if (images[product.name]) {
  image.src = `/images/${images[product.name]}`;
} else {
  image.hidden = true;
}
  image.alt = product.name;

  const name = document.createElement('h3');
  name.textContent = product.name;

  const price = document.createElement('p');
  price.textContent = `$${Number(product.price).toFixed(2)}`;

const addButton = document.createElement('button');
addButton.textContent = 'Add to Cart';
addButton.className = 'add-to-cart-button';

const message = document.createElement('p');

addButton.addEventListener('click', async () => {
  addButton.disabled = true;
  message.textContent = 'Adding...';

  try {
    const response = await fetch('/api/cart', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      credentials: 'same-origin',
      body: JSON.stringify({
        product_id: product.id,
        qty: 1
      })
    });

    const result = await response.json();

    if (!response.ok) {
      if (response.status === 401) {
        message.textContent = 'Please log in first.';
      } else {
        message.textContent = result.error || 'Could not add product.';
      }
      return;
    }

    message.textContent = 'Added to cart successfully!';
  } catch (error) {
    message.textContent = 'Connection error.';
  } finally {
    addButton.disabled = false;
  }
});

card.append(image, name, price, addButton, message);  productList.appendChild(card);
});


      if (banner) banner.style.display = 'none';
    } catch (error) {
      if (banner) {
        banner.textContent = 'Could not load products.';
        banner.style.display = 'block';
      }
    }
  }

  searchInput.addEventListener('input', filterProducts);
  categoryFilter.addEventListener('change', filterProducts);

  loadCategories();
  filterProducts();
});
