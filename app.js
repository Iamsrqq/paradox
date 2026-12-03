(function () {
  function applyJKTheme(theme) {
    var root = document.documentElement;
    root.setAttribute('data-theme', theme);
    try {
      localStorage.setItem('jk_theme', theme);
    } catch (e) {}

    var label = document.getElementById('themeText');
    if (label) {
      label.textContent = theme === 'dark' ? 'Dark' : 'Light';
    }
  }

  window.toggleJKTheme = function () {
    var current = document.documentElement.getAttribute('data-theme') || 'light';
    var next = current === 'dark' ? 'light' : 'dark';
    applyJKTheme(next);
  };

  document.addEventListener('DOMContentLoaded', function () {
    var saved = 'light';
    try {
      saved = localStorage.getItem('jk_theme') || 'light';
    } catch (e) {}
    applyJKTheme(saved);

    var toggle = document.getElementById('menuToggle');
    var sidebar = document.getElementById('sidebar');
    if (toggle && sidebar) {
      toggle.addEventListener('click', function () {
        sidebar.classList.toggle('open'); var bd = document.getElementById('sidebarBackdrop'); if (bd) bd.classList.toggle('open');
      });
    }

    // Auto-fill service fee on application form
    var service = document.getElementById('serviceSelect');
    var fee = document.getElementById('feeInput');
    if (service && fee) {
      service.addEventListener('change', function () {
        var option = service.options[service.selectedIndex];
        if (option && option.dataset.fee !== undefined) {
          fee.value = option.dataset.fee;
        }
      });
    }

    // Live ₹1 = 1 Credit preview in QR recharge form
    var rechargeInput = document.getElementById('rechargeAmountInput');
    var creditPreview = document.getElementById('creditPreviewText');
    if (rechargeInput && creditPreview) {
      rechargeInput.addEventListener('input', function () {
        var val = parseFloat(rechargeInput.value) || 0;
        creditPreview.textContent = 'You will receive: ' + val.toFixed(2) + ' Credits (₹1 = 1 Credit)';
      });
    }
  });
})();

document.addEventListener('click', function(e) {
  if (e.target && e.target.id === 'sidebarBackdrop') {
    var sb = document.getElementById('sidebar');
    if (sb) sb.classList.remove('open');
    e.target.classList.remove('open');
  }
});


window.toggleRemarkInput = function (selectEl) {
  if (!selectEl || !selectEl.form) return;
  var remarkInput = selectEl.form.querySelector('.remark-input-box');
  if (!remarkInput) return;
  if (selectEl.value === 'rejected') {
    remarkInput.style.display = 'block';
    remarkInput.required = true;
    remarkInput.focus();
  } else {
    remarkInput.style.display = 'none';
    remarkInput.required = false;
  }
};


// Client-side Indian Mobile Number & Email Format Validation
(function () {
  function isValidMobile(val) {
    var digits = (val || '').replace(/\D+/g, '');
    if (digits.length === 12 && digits.indexOf('91') === 0) digits = digits.slice(2);
    if (digits.length === 11 && digits.indexOf('0') === 0) digits = digits.slice(1);
    return /^[6-9]\d{9}$/.test(digits);
  }

  function isValidEmail(val) {
    var v = (val || '').trim();
    return /^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}$/.test(v);
  }

  function setFieldStatus(input, valid, msg) {
    var errEl = input.parentElement ? input.parentElement.querySelector('.field-invalid-msg') : null;
    if (!errEl && input.parentElement) {
      errEl = document.createElement('small');
      errEl.className = 'field-invalid-msg';
      errEl.style.color = '#ef4444';
      errEl.style.fontWeight = '600';
      input.parentElement.appendChild(errEl);
    }
    if (!valid) {
      input.style.borderColor = '#ef4444';
      if (errEl) errEl.textContent = msg;
    } else {
      input.style.borderColor = '';
      if (errEl) errEl.textContent = '';
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    var forms = document.querySelectorAll('form[data-validate-contact="1"]');
    forms.forEach(function (form) {
      var phoneInputs = form.querySelectorAll('input[name="phone"], input[name="mobile_number"]');
      var emailInputs = form.querySelectorAll('input[name="email"]');

      phoneInputs.forEach(function (inp) {
        inp.addEventListener('blur', function () {
          if (inp.value.trim() !== '' || inp.required) {
            setFieldStatus(inp, isValidMobile(inp.value), 'Invalid mobile number format (enter 10-digit mobile starting with 6-9)');
          }
        });
      });

      emailInputs.forEach(function (inp) {
        inp.addEventListener('blur', function () {
          if (inp.value.trim() !== '' || inp.required) {
            setFieldStatus(inp, isValidEmail(inp.value), 'Invalid email format (e.g. name@example.com)');
          }
        });
      });

      form.addEventListener('submit', function (e) {
        var ok = true;
        phoneInputs.forEach(function (inp) {
          if (inp.value.trim() !== '' || inp.required) {
            if (!isValidMobile(inp.value)) {
              setFieldStatus(inp, false, 'Invalid mobile number format (enter 10-digit mobile starting with 6-9)');
              ok = false;
            }
          }
        });
        emailInputs.forEach(function (inp) {
          if (inp.value.trim() !== '' || inp.required) {
            if (!isValidEmail(inp.value)) {
              setFieldStatus(inp, false, 'Invalid email format (e.g. name@example.com)');
              ok = false;
            }
          }
        });
        if (!ok) {
          e.preventDefault();
        }
      });
    });
  });
})();


// Live Profile DP Preview before upload
document.addEventListener('DOMContentLoaded', function () {
  var dpInput = document.getElementById('dpFileInput');
  var dpImg   = document.getElementById('dpPreviewImg');
  var dpInit  = document.getElementById('dpInitialFallback');
  if (dpInput && dpImg) {
    dpInput.addEventListener('change', function () {
      var file = dpInput.files && dpInput.files[0];
      if (!file) return;
      var reader = new FileReader();
      reader.onload = function (ev) {
        dpImg.src = ev.target.result;
        dpImg.style.display = 'block';
        if (dpInit) dpInit.style.display = 'none';
      };
      reader.readAsDataURL(file);
    });
  }
});


// 3 Role Login Buttons Toggle on Login Page
document.addEventListener('DOMContentLoaded', function () {
  var triggerBtn  = document.getElementById('mainLoginTriggerBtn');
  var roleGroup   = document.getElementById('roleLoginButtonsGroup');
  var roleForm    = document.getElementById('roleLoginForm');
  var roleInput   = document.getElementById('loginRoleInput');
  var headingEl   = document.getElementById('selectedRoleHeading');
  var subEl       = document.getElementById('selectedRoleSub');
  var userLabelEl = document.getElementById('usernameFieldLabel');
  var submitBtn   = document.getElementById('submitRoleLoginBtn');

  var roleMeta = {
    admin: {
      title: '1. Admin Login',
      sub: 'Sign in with your Admin Email or Mobile number.',
      label: 'Admin Email or Mobile Number',
      btn: 'Sign in as Admin →'
    },
    customer: {
      title: '2. Customer Login',
      sub: 'Sign in with your Mobile Number or Username to view offers & coupons.',
      label: 'Customer Mobile Number or Username',
      btn: 'Sign in as Customer →'
    },
    operator: {
      title: '3. Operator Login',
      sub: 'Sign in with your approved Operator Email or Mobile number.',
      label: 'Operator Email or Mobile Number',
      btn: 'Sign in as Operator →'
    }
  };

  if (triggerBtn && roleGroup) {
    triggerBtn.addEventListener('click', function () {
      roleGroup.classList.toggle('open');
    });
  }

  var choiceBtns = document.querySelectorAll('.role-choice-btn');
  choiceBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var role = btn.getAttribute('data-role');
      if (!roleMeta[role]) return;
      choiceBtns.forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      if (roleInput) roleInput.value = role;
      if (headingEl) headingEl.textContent = roleMeta[role].title;
      if (subEl) subEl.textContent = roleMeta[role].sub;
      if (userLabelEl) userLabelEl.textContent = roleMeta[role].label;
      if (submitBtn) submitBtn.textContent = roleMeta[role].btn;
      if (roleForm) roleForm.style.display = 'grid';
    });
  });
});

window.copyCustomerCoupon = function () {
  var codeEl = document.getElementById('customerCouponCode');
  if (!codeEl) return;
  var txt = codeEl.textContent.trim();
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(txt).then(function () {
      alert('Coupon code copied: ' + txt);
    });
  } else {
    alert('Your Coupon Code: ' + txt);
  }
};


window.toggleCouponDiscountMode = function (mode) {
  var pctEl = document.getElementById('couponPercentField');
  var amtEl = document.getElementById('couponAmountField');
  if (!pctEl || !amtEl) return;
  if (mode === 'amount') {
    pctEl.style.display = 'none';
    amtEl.style.display = 'grid';
  } else {
    pctEl.style.display = 'grid';
    amtEl.style.display = 'none';
  }
};
