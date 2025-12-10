// Theme + mobile dropdown (hamburger -> panel)
(function () {
  'use strict';

  const root = document.documentElement;
  const body = document.body;
  const header = document.querySelector('header');
  const btnTheme = document.getElementById('btn-theme');
  const navToggle = document.getElementById('nav-toggle');
  const panel = document.getElementById('mobile-panel');
  const scrollTopBtn = document.getElementById('scrollTop');

  // ===== DEBOUNCE UTILITY =====
  function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
      const later = () => {
        clearTimeout(timeout);
        func(...args);
      };
      clearTimeout(timeout);
      timeout = setTimeout(later, wait);
    };
  }

  // ===== HEADER HEIGHT & SCROLL =====
  const setHeaderH = debounce(() => {
    if (header) {
      const h = Math.round(header.getBoundingClientRect().height);
      root.style.setProperty('--header-h', `${h}px`);
    }
  }, 150);

  setHeaderH();
  window.addEventListener('resize', setHeaderH, { passive: true });

  const onHeaderScroll = debounce(() => {
    if (window.scrollY > 10) {
      header?.classList.add('scrolled');
    } else {
      header?.classList.remove('scrolled');
    }
  }, 50);

  window.addEventListener('scroll', onHeaderScroll, { passive: true });

  // ===== SCROLL-TO-TOP BUTTON =====
  if (scrollTopBtn) {
    const onScroll = () => {
      scrollTopBtn.classList.toggle('show', window.scrollY > 300);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    scrollTopBtn.addEventListener('click', () => {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    onScroll();
  }

  // ===== THEME TOGGLE MODULE =====
  (function themeModule() {
    const THEME_KEY = 'theme';
    const DARK = 'dark';
    const LIGHT = 'light';

    const getTheme = () => root.getAttribute('data-theme') || LIGHT;

    const setTheme = (theme) => {
      if (theme !== DARK && theme !== LIGHT) return;

      root.setAttribute('data-theme', theme);
      root.style.colorScheme = theme;

      try {
        localStorage.setItem(THEME_KEY, theme);
      } catch (e) {
        console.warn('localStorage unavailable:', e.message);
      }

      if (btnTheme) {
        btnTheme.setAttribute('aria-pressed', String(theme === DARK));
      }

      window.dispatchEvent(new CustomEvent('themechange', { detail: { theme } }));
    };

    if (btnTheme) {
      btnTheme.setAttribute('aria-pressed', String(getTheme() === DARK));
      btnTheme.addEventListener('click', (e) => {
        e.stopPropagation();
        const currentTheme = getTheme();
        setTheme(currentTheme === DARK ? LIGHT : DARK);
      });
    }

    window.setTheme = setTheme;
    window.getTheme = getTheme;
  })();

  // ===== MOBILE PANEL MODULE =====
  (function mobileNavModule() {
    let isOpen = false;
    let transitionTimeout = null;

    const openPanel = () => {
      if (isOpen || !panel || !navToggle) return;
      isOpen = true;

      panel.hidden = false;
      navToggle.setAttribute('aria-expanded', 'true');
      body.classList.add('nav-open');

      requestAnimationFrame(() => {
        panel.classList.add('open');
      });
    };

    const closePanel = () => {
      if (!isOpen || !panel || !navToggle) return;
      isOpen = false;

      panel.classList.remove('open');
      navToggle.setAttribute('aria-expanded', 'false');
      body.classList.remove('nav-open');

      const handleTransitionEnd = (e) => {
        if (e.target === panel && !panel.classList.contains('open')) {
          panel.hidden = true;
          panel.removeEventListener('transitionend', handleTransitionEnd);
        }
      };

      panel.addEventListener('transitionend', handleTransitionEnd, { once: true });

      clearTimeout(transitionTimeout);
      transitionTimeout = setTimeout(() => {
        if (!panel.classList.contains('open')) {
          panel.hidden = true;
        }
      }, 350);
    };

    const togglePanel = () => {
      isOpen ? closePanel() : openPanel();
    };

    if (navToggle) {
      navToggle.addEventListener('click', (e) => {
        e.stopPropagation();
        togglePanel();
      });
    }

    // Click-away to close
    document.addEventListener('click', (e) => {
      if (!isOpen || !panel) return;

      const target = e.target;
      const isInPanel = panel.contains(target);
      const isNavToggle = navToggle && navToggle.contains(target);
      const isThemeBtn = btnTheme && btnTheme.contains(target);
      const isScrollTop = scrollTopBtn && scrollTopBtn.contains(target);

      if (!isInPanel && !isNavToggle && !isThemeBtn && !isScrollTop) {
        closePanel();
      }
    }, { capture: true });

    // ESC key closes panel
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && isOpen) {
        closePanel();
        navToggle?.focus();
      }
    });

    // Close when clicking link
    panel?.addEventListener('click', (e) => {
      if (e.target.closest('a')) {
        closePanel();
      }
    });

    window.togglePanel = togglePanel;
    window.closePanel = closePanel;
    window.openPanel = openPanel;
  })();

  // ===== FOOTER YEAR =====
  const yEl = document.getElementById('year');
  if (yEl) {
    yEl.textContent = String(new Date().getFullYear());
  }
})();

// ===== PRICING TOGGLE MODULE =====
(function pricingModule() {
  const toggle = document.getElementById('billing-toggle');
  if (!toggle) return;

  const values = Array.from(document.querySelectorAll('.price-card .value'));
  if (!values.length) return;

  const updatePrices = (isAnnual) => {
    values.forEach((el) => {
      const monthlyPrice = el.getAttribute('data-m');
      const yearlyPrice = el.getAttribute('data-y');
      const priceContainer = el.closest('.price');
      const perEl = priceContainer?.querySelector('.per');

      if (isAnnual) {
        if (yearlyPrice) el.textContent = yearlyPrice;
        if (perEl) perEl.textContent = '/yr';
      } else {
        if (monthlyPrice) el.textContent = monthlyPrice;
        if (perEl) perEl.textContent = '/mo';
      }
    });

    window.dispatchEvent(new CustomEvent('billingchange', { detail: { isAnnual } }));
  };

  toggle.addEventListener('change', () => {
    updatePrices(toggle.checked);
  });

  updatePrices(false);

  window.setBillingMode = (isAnnual) => {
    toggle.checked = isAnnual;
    updatePrices(isAnnual);
  };

  window.getBillingMode = () => toggle.checked;
})();


// ===== CONTACT FORM MODULE =====
(function contactFormModule() {
  const form = document.getElementById('contact-form');
  if (!form) return;

  const submitBtn = form.querySelector('button[type="submit"]');
  const csrfInput = form.querySelector('input[name="csrf_token"]');
  const messageEl = form.querySelector('.form-message');

  if (!submitBtn || !csrfInput) return;

  // ===== CSRF TOKEN MANAGEMENT =====
  const getCsrfToken = async () => {
    const metaToken = document.querySelector('meta[name="csrf_token"]')?.content;
    if (metaToken && metaToken.trim()) return metaToken;

    const stored = sessionStorage.getItem('csrf_token');
    if (stored) return stored;

    // Fetch new token from PHP
    try {
      const response = await fetch(form.action || './contact.php', { 
        method: 'GET',
        headers: { 'Accept': 'application/json' }
      });
      const data = await response.json();
      if (data.csrf_token) {
        sessionStorage.setItem('csrf_token', data.csrf_token);
        return data.csrf_token;
      }
    } catch (err) {
      console.warn('Failed to fetch CSRF token:', err);
    }

    return '';
  };

  // Set initial CSRF token
  getCsrfToken().then(token => {
    csrfInput.value = token;
  });

  // ===== MESSAGE DISPLAY =====
  const showMessage = (text, isSuccess = false, duration = 5000) => {
    if (!messageEl) return;

    messageEl.textContent = text;
    messageEl.className = `form-message ${isSuccess ? 'success' : 'error'}`;
    messageEl.setAttribute('role', 'alert');
    messageEl.style.display = 'block';

    if (!isSuccess && duration > 0) {
      setTimeout(() => {
        messageEl.style.display = 'none';
      }, duration);
    }
  };

  const clearMessage = () => {
    if (messageEl) {
      messageEl.style.display = 'none';
      messageEl.removeAttribute('role');
    }
  };

  // ===== SUBMIT STATE =====
  const setSubmitState = (isLoading) => {
    submitBtn.disabled = isLoading;
    submitBtn.setAttribute('aria-busy', String(isLoading));

    if (isLoading) {
      submitBtn.dataset.originalText = submitBtn.textContent;
      submitBtn.textContent = 'Sending...';
    } else {
      submitBtn.textContent = submitBtn.dataset.originalText || 'Send';
    }
  };

  // ===== FORM VALIDATION =====
  const validateForm = () => {
    const errors = [];
    const nameInput = form.querySelector('input[name="name"]');
    const emailInput = form.querySelector('input[name="email"]');
    const messageInput = form.querySelector('textarea[name="message"]');

    if (!nameInput?.value.trim()) {
      errors.push('Name is required');
    }
    if (!emailInput?.value.trim()) {
      errors.push('Email is required');
    } else if (!emailInput.checkValidity()) {
      errors.push('Please enter a valid email');
    }
    if (!messageInput?.value.trim()) {
      errors.push('Message is required');
    } else if (messageInput.value.trim().length < 5) {
      errors.push('Message must be at least 5 characters');
    }

    return errors;
  };

  // ===== FORM SUBMISSION =====
  form.addEventListener('submit', async (e) => {
    e.preventDefault();

    clearMessage();

    const validationErrors = validateForm();
    if (validationErrors.length > 0) {
      showMessage(validationErrors.join(', '), false);
      return;
    }

    setSubmitState(true);

    try {
      // Ensure CSRF token is fresh
      const freshToken = await getCsrfToken();
      csrfInput.value = freshToken;

      const formData = new FormData(form);
      const response = await fetch(form.action || './contact.php', {
        method: 'POST',
        body: formData,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
        },
      });

      const data = await response.json();

      if (response.ok && data.success) {
        form.reset();
        const newToken = await getCsrfToken();
        csrfInput.value = newToken;
        showMessage(data.message || 'Message sent successfully!', true, 0);

        window.dispatchEvent(new CustomEvent('formsubmitted', { 
          detail: { success: true, data } 
        }));

        // Scroll to message
        setTimeout(() => {
          messageEl?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, 100);
      } else {
        showMessage(data.error || 'Failed to send message. Please try again.', false);
        window.dispatchEvent(new CustomEvent('formsubmitted', { 
          detail: { success: false, error: data.error } 
        }));
      }
    } catch (err) {
      console.error('Form submission error:', err);
      showMessage('Network error. Please check your connection and try again.', false);
      window.dispatchEvent(new CustomEvent('formsubmitted', { 
        detail: { success: false, error: 'Network error' } 
      }));
    } finally {
      setSubmitState(false);
    }
  });

  // ===== PUBLIC API =====
  window.submitContactForm = () => {
    form.dispatchEvent(new Event('submit'));
  };

  window.resetContactForm = () => {
    form.reset();
    clearMessage();
  };

  window.getContactFormData = () => new FormData(form);
})();

// ===== SMOOTH SCROLL FALLBACK =====
if (!('scrollBehavior' in document.documentElement.style)) {
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[href^="#"]');
    if (link) {
      const target = document.querySelector(link.getAttribute('href'));
      if (target) {
        e.preventDefault();
        target.scrollIntoView({ behavior: 'smooth' });
      }
    }
  });
}

// ===== PERFORMANCE MONITORING =====
if (window.performance && window.performance.timing) {
  window.addEventListener('load', () => {
    const perfData = window.performance.timing;
    const pageLoadTime = perfData.loadEventEnd - perfData.navigationStart;
    const contentLoadTime = perfData.domContentLoadedEventEnd - perfData.navigationStart;
    
    console.info(`%c⚡ AetherOne Performance`, 'color: #6e5bff; font-weight: bold;');
    console.info(`Page Load Time: ${pageLoadTime}ms`);
    console.info(`DOM Content Loaded: ${contentLoadTime}ms`);
  });
}

// ===== GLOBAL ERROR HANDLER =====
window.addEventListener('error', (e) => {
  console.error('Global error:', e.error);
});

window.addEventListener('unhandledrejection', (e) => {
  console.error('Unhandled rejection:', e.reason);
});




