/******/ (() => { // webpackBootstrap
/******/ 	"use strict";
/******/ 	// The require scope
/******/ 	const __webpack_require__ = {};
/******/ 	
/************************************************************************/
/******/ 	/* webpack/runtime/compat get default export */
/******/ 	// getDefaultExport function for compatibility with non-harmony modules
/******/ 	__webpack_require__.n = (module) => {
/******/ 		const getter = module && module.__esModule ?
/******/ 			() => (module['default']) :
/******/ 			() => (module);
/******/ 		__webpack_require__.d(getter, { a: getter });
/******/ 		return getter;
/******/ 	};
/******/ 	
/******/ 	/* webpack/runtime/define property getters */
/******/ 	// define getter/value functions for harmony exports
/******/ 	__webpack_require__.d = (exports, definition) => {
/******/ 		for(var key in definition) {
/******/ 			if(__webpack_require__.o(definition, key) && !__webpack_require__.o(exports, key)) {
/******/ 				Object.defineProperty(exports, key, { enumerable: true, get: definition[key] });
/******/ 			}
/******/ 		}
/******/ 	};
/******/ 	
/******/ 	/* webpack/runtime/hasOwnProperty shorthand */
/******/ 	__webpack_require__.o = (obj, prop) => (Object.hasOwn(obj, prop));
/******/ 	
/************************************************************************/

;// external ["wp","element"]
const external_wp_element_namespaceObject = window["wp"]["element"];
;// external ["wp","i18n"]
const external_wp_i18n_namespaceObject = window["wp"]["i18n"];
;// ./vendor/mhm/ui-core/src-react/components/ErrorBoundary.jsx


/**
 * Catches a render error in its subtree and shows the host's fallback instead.
 *
 * The wording is a prop, not a built-in string: ui-core is a package, not a plugin, so it
 * has no text domain of its own and cannot ship a translatable message. Passing the
 * fallback in also keeps @wordpress/components out of this package's dependency surface.
 */
class ErrorBoundary extends external_wp_element_namespaceObject.Component {
  state = {
    hasError: false
  };
  static getDerivedStateFromError() {
    return {
      hasError: true
    };
  }
  render() {
    if (this.state.hasError) {
      return this.props.fallback ?? null;
    }
    return this.props.children;
  }
}
/* harmony default export */ const components_ErrorBoundary = (ErrorBoundary);
;// external "ReactJSXRuntime"
const external_ReactJSXRuntime_namespaceObject = window["ReactJSXRuntime"];
;// ./src-react/InlineNotice.jsx

/**
 * Admin notice that WordPress leaves where React rendered it.
 *
 * wp-admin/js/common.js moves every `div.notice` without the `inline` class
 * next to the page heading. Moving a node React owns makes the next update
 * throw NotFoundError and blanks the whole screen (measured 2026-12-23).
 * ui-core's Notice does not set the class (0.9.0 through 0.29.4) and takes no
 * className; replace this file with it once it does.
 *
 * Errors are announced through role="alert". Other tones are silent here: the
 * app's live region announces them.
 *
 * @param {Object} props
 * @param {string} [props.tone]   success | warning | error | info.
 * @param {*}      props.children Translated message.
 * @param {*}      [props.action] Optional button under the message.
 */
function InlineNotice({
  tone = 'info',
  children,
  action
}) {
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
    className: `notice notice-${tone} inline mhmui-notice`,
    role: 'error' === tone ? 'alert' : undefined,
    children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
      children: children
    }), action && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
      children: action
    })]
  });
}
;// ./vendor/mhm/ui-core/src-react/components/Widget.jsx

/**
 * A titled panel -- the box most admin screens are made of.
 *
 * @param {Object} props
 * @param {string} props.title      Translated title.
 * @param {string} [props.subtitle] Translated subtitle.
 * @param {string} [props.icon]     Dashicons class suffix.
 * @param {*}      [props.actions]  Nodes rendered at the right of the header.
 * @param {*}      props.children   Body.
 */
function Widget({
  title,
  subtitle,
  icon,
  actions,
  children
}) {
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("section", {
    className: "mhmui-widget",
    children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("header", {
      className: "mhmui-widget__header",
      children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("h3", {
        className: "mhmui-widget__title",
        children: [icon && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
          className: `dashicons dashicons-${icon}`,
          "aria-hidden": "true"
        }), title, subtitle && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
          className: "mhmui-widget__subtitle",
          children: subtitle
        })]
      }), actions && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
        className: "mhmui-widget__actions",
        children: actions
      })]
    }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
      className: "mhmui-widget__body",
      children: children
    })]
  });
}
;// external ["wp","apiFetch"]
const external_wp_apiFetch_namespaceObject = window["wp"]["apiFetch"];
var external_wp_apiFetch_default = /*#__PURE__*/__webpack_require__.n(external_wp_apiFetch_namespaceObject);
;// ./src-react/api.js


/**
 * Search WooCommerce orders via POST body ONLY so PII terms never appear in
 * URLs, browser history, or web-server access logs (PRD 6.4, 10).
 *
 * @param {Object}      params
 * @param {string}      params.term
 * @param {string|null} [params.cursor]
 * @param {number}      [params.limit]
 * @param {AbortSignal} [params.signal]
 * @return {Promise<Object>} Search response payload.
 */
function searchOrders({
  term,
  cursor = null,
  limit = 25,
  signal
}) {
  const data = {
    term,
    limit
  };
  if (cursor) {
    data.cursor = cursor;
  }
  return external_wp_apiFetch_default()({
    path: '/mhm-order-finder/v1/orders/search',
    method: 'POST',
    data,
    signal
  });
}

/**
 * Fetch the object-authorized allowlist detail for a single order.
 *
 * @param {number}      orderId
 * @param {Object}      [options]
 * @param {AbortSignal} [options.signal]
 * @return {Promise<Object>} Order detail payload.
 */
function fetchOrderDetail(orderId, {
  signal
} = {}) {
  return external_wp_apiFetch_default()({
    path: `/mhm-order-finder/v1/orders/${encodeURIComponent(String(orderId))}`,
    method: 'GET',
    signal
  });
}
;// ./src-react/formatCount.js
/**
 * Group a count the way the admin language does it (1,284 or 1.284).
 *
 * WordPress puts its locale into <html lang>, and a few of them are not valid
 * language tags ("pt-PT-ao90"). Intl throws on those, and a throw while
 * rendering takes the whole screen down.
 *
 * @param {number} count
 * @return {string} Formatted count.
 */
function formatCount(count) {
  try {
    return new Intl.NumberFormat(document.documentElement.lang || undefined).format(count);
  } catch (_err) {
    return new Intl.NumberFormat().format(count);
  }
}
;// ./vendor/mhm/ui-core/src-react/components/StatusBadge.jsx

/**
 * A status pill.
 *
 * The consumer maps its own domain statuses onto the five tones; the package
 * does not know what "confirmed" means, only what "success" looks like.
 *
 * @param {Object} props
 * @param {string} props.children Translated status text.
 * @param {string} [props.tone]   success | warning | danger | info | neutral.
 */
function StatusBadge({
  children,
  tone = 'neutral'
}) {
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
    className: `mhmui-status mhmui-status--${tone}`,
    children: children
  });
}
;// ./src-react/statusTone.js


/**
 * Map WooCommerce order status slugs onto ui-core StatusBadge tones.
 *
 * @param {string} status Order status slug without wc- prefix.
 * @return {'success'|'warning'|'danger'|'info'|'neutral'} Badge tone.
 */
function statusToTone(status) {
  switch (status) {
    case 'completed':
      return 'success';
    case 'processing':
      return 'info';
    case 'on-hold':
    case 'pending':
      return 'warning';
    case 'failed':
    case 'cancelled':
    case 'refunded':
      return 'danger';
    default:
      return 'neutral';
  }
}

/**
 * Human-readable translated labels for allowlisted match field keys.
 *
 * @param {string} fieldKey Search field identifier.
 * @return {string} Translated label.
 */
function fieldLabel(fieldKey) {
  switch (fieldKey) {
    case 'order_number':
      return (0,external_wp_i18n_namespaceObject.__)('Order number', 'mhm-order-finder');
    case 'tracking':
      return (0,external_wp_i18n_namespaceObject.__)('Tracking', 'mhm-order-finder');
    case 'phone':
      return (0,external_wp_i18n_namespaceObject.__)('Phone', 'mhm-order-finder');
    case 'email':
      return (0,external_wp_i18n_namespaceObject.__)('Email', 'mhm-order-finder');
    case 'name':
      return (0,external_wp_i18n_namespaceObject.__)('Customer', 'mhm-order-finder');
    case 'company':
      return (0,external_wp_i18n_namespaceObject.__)('Company', 'mhm-order-finder');
    case 'address':
      return (0,external_wp_i18n_namespaceObject.__)('Address', 'mhm-order-finder');
    default:
      return fieldKey;
  }
}
;// ./src-react/OrderDetailDrawer.jsx







const FOCUSABLE = 'a[href], button:not([disabled])';

/**
 * Put a full value shown in the drawer on the clipboard.
 *
 * @param {string} value Full value to copy.
 * @return {Promise<boolean>} Whether the browser accepted it.
 */
async function writeClipboard(value) {
  try {
    await navigator.clipboard.writeText(value);
    return true;
  } catch (_err) {
    // Refused by the user or the browser, or the page is not served over HTTPS.
    return false;
  }
}

/**
 * Accessible slide-over order detail drawer.
 *
 * Security & a11y invariants (PRD 6.4, 14; Faz 0A obligation #9):
 *   - Focus moves into the dialog on open and Tab keeps it there; Escape or
 *     Close restores focus to the triggering row button.
 *   - Closing clears all full sensitive order data from parent state
 *     immediately; unmounted drawer leaves zero full PII in the DOM.
 *   - Quick-copy buttons exist ONLY here on displayed, authorized values. The
 *     confirmation is visible and never repeats the copied value.
 *
 * The parent mounts one drawer per order (`key`), so no state carries over.
 *
 * @param {Object}      props
 * @param {Object|null} props.detail
 * @param {boolean}     props.loading
 * @param {string|null} props.error
 * @param {Function}    props.onClose
 */
function OrderDetailDrawer({
  detail,
  loading,
  error,
  onClose
}) {
  const dialogRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const [status, setStatus] = (0,external_wp_element_namespaceObject.useState)(null);
  const copy = async (value, confirmation) => {
    // Emptied first so that copying the same value again is announced again.
    setStatus(null);
    const ok = await writeClipboard(value);
    setStatus({
      tone: ok ? 'ok' : 'failed',
      message: ok ? confirmation : (0,external_wp_i18n_namespaceObject.__)('The value could not be copied. Select it and copy it by hand.', 'mhm-order-finder')
    });
  };
  (0,external_wp_element_namespaceObject.useEffect)(() => {
    dialogRef.current.focus();
  }, []);

  // Set after mounting: a live region that enters the page with its text
  // already in it is not announced. The sighted see the order appear, so
  // "loaded" is for screen readers only. Errors announce themselves.
  (0,external_wp_element_namespaceObject.useEffect)(() => {
    if (loading) {
      setStatus({
        tone: 'loading',
        message: (0,external_wp_i18n_namespaceObject.__)('Loading order details…', 'mhm-order-finder')
      });
    } else {
      setStatus(error ? null : {
        tone: 'loaded',
        message: (0,external_wp_i18n_namespaceObject.__)('Order details loaded.', 'mhm-order-finder')
      });
    }
  }, [loading, error]);
  (0,external_wp_element_namespaceObject.useEffect)(() => {
    const onKeyDown = event => {
      if ('Escape' === event.key) {
        event.preventDefault();
        onClose();
        return;
      }
      if ('Tab' !== event.key) {
        return;
      }
      const dialog = dialogRef.current;
      const stops = dialog.querySelectorAll(FOCUSABLE);
      const first = stops[0];
      const last = stops[stops.length - 1];
      const current = dialog.ownerDocument.activeElement;
      const outside = !dialog.contains(current);
      if (event.shiftKey && (outside || current === first || current === dialog)) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && (outside || current === last)) {
        event.preventDefault();
        first.focus();
      }
    };
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [onClose]);
  const billingLine = detail ? detail.billing_address_display : '';
  const shippingLine = detail ? detail.shipping_address_display : '';
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
    className: "mhmof-drawer-backdrop",
    onClick: event => {
      if (event.target === event.currentTarget) {
        onClose();
      }
    },
    children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
      ref: dialogRef,
      className: "mhmof-drawer",
      role: "dialog",
      "aria-modal": "true",
      "aria-labelledby": "mhmof-drawer-title",
      tabIndex: -1,
      children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("header", {
        className: "mhmof-drawer__header",
        children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("h2", {
          id: "mhmof-drawer-title",
          className: "mhmof-drawer__title",
          children: detail ? (0,external_wp_i18n_namespaceObject.sprintf)(/* translators: %s: WooCommerce order number. */
          (0,external_wp_i18n_namespaceObject.__)('Order #%s', 'mhm-order-finder'), detail.order_number) : (0,external_wp_i18n_namespaceObject.__)('Order Details', 'mhm-order-finder')
        }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "button",
          className: "button button-secondary",
          onClick: onClose,
          children: (0,external_wp_i18n_namespaceObject.__)('Close', 'mhm-order-finder')
        })]
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
        className: status && 'loaded' === status.tone ? 'screen-reader-text' : `mhmof-drawer__status mhmof-drawer__status--${status ? status.tone : 'idle'}`,
        role: "status",
        children: status && status.message
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
        className: "mhmof-drawer__body",
        children: [error && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(InlineNotice, {
          tone: "error",
          children: error
        }), !loading && !error && detail && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)(external_ReactJSXRuntime_namespaceObject.Fragment, {
          children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("section", {
            className: "mhmof-drawer__section",
            children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("h3", {
              children: (0,external_wp_i18n_namespaceObject.__)('Summary', 'mhm-order-finder')
            }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dl", {
              className: "mhmof-dl",
              children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Status', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(StatusBadge, {
                    tone: statusToTone(detail.status),
                    children: detail.status_label || detail.status
                  })
                })]
              }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Date', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: detail.date_created_display || '—'
                })]
              }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Total', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: detail.total_display
                })]
              }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Items', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: formatCount(detail.items_count)
                })]
              }), detail.payment_method_title && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Payment', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: detail.payment_method_title
                })]
              })]
            })]
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("section", {
            className: "mhmof-drawer__section",
            children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("h3", {
              children: (0,external_wp_i18n_namespaceObject.__)('Customer & Contact', 'mhm-order-finder')
            }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dl", {
              className: "mhmof-dl",
              children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Customer', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: detail.customer_name || '—'
                })]
              }), detail.company && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Company', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: detail.company
                })]
              }), detail.phone && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row mhmof-dl__row--copy",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Phone', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dd", {
                  children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                    dir: "ltr",
                    children: detail.phone
                  }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
                    type: "button",
                    className: "button button-small",
                    onClick: () => copy(detail.phone, (0,external_wp_i18n_namespaceObject.__)('Phone number copied to clipboard.', 'mhm-order-finder')),
                    children: (0,external_wp_i18n_namespaceObject.__)('Copy phone', 'mhm-order-finder')
                  })]
                })]
              }), detail.email && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row mhmof-dl__row--copy",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Email', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dd", {
                  children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                    dir: "ltr",
                    children: detail.email
                  }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
                    type: "button",
                    className: "button button-small",
                    onClick: () => copy(detail.email, (0,external_wp_i18n_namespaceObject.__)('Email address copied to clipboard.', 'mhm-order-finder')),
                    children: (0,external_wp_i18n_namespaceObject.__)('Copy email', 'mhm-order-finder')
                  })]
                })]
              })]
            })]
          }), (billingLine || shippingLine) && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("section", {
            className: "mhmof-drawer__section",
            children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("h3", {
              children: (0,external_wp_i18n_namespaceObject.__)('Addresses', 'mhm-order-finder')
            }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dl", {
              className: "mhmof-dl",
              children: [billingLine && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Billing', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: billingLine
                })]
              }), shippingLine && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Shipping', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: shippingLine
                })]
              })]
            })]
          }), Array.isArray(detail.tracking) && detail.tracking.length > 0 && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("section", {
            className: "mhmof-drawer__section",
            children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("h3", {
              children: (0,external_wp_i18n_namespaceObject.__)('Shipment Tracking', 'mhm-order-finder')
            }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dl", {
              className: "mhmof-dl",
              children: detail.tracking.map((item, index) => /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row mhmof-dl__row--copy",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: item.provider || (0,external_wp_i18n_namespaceObject.__)('Carrier', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dd", {
                  children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                    dir: "ltr",
                    children: item.number
                  }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
                    type: "button",
                    className: "button button-small",
                    onClick: () => copy(item.number, (0,external_wp_i18n_namespaceObject.__)('Tracking number copied to clipboard.', 'mhm-order-finder')),
                    children: (0,external_wp_i18n_namespaceObject.__)('Copy tracking', 'mhm-order-finder')
                  })]
                })]
              }, `${item.number}-${index}`))
            })]
          })]
        })]
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("footer", {
        className: "mhmof-drawer__footer",
        children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "button",
          className: "button button-secondary",
          onClick: onClose,
          children: (0,external_wp_i18n_namespaceObject.__)('Close', 'mhm-order-finder')
        }), detail && detail.edit_url && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("a", {
          className: "button button-primary",
          href: detail.edit_url,
          children: (0,external_wp_i18n_namespaceObject.__)('Open in WooCommerce', 'mhm-order-finder')
        })]
      })]
    })
  });
}
;// ./src-react/OrderResultsTable.jsx





const TRACKING_SHOWN = 2;

/**
 * Masked tracking numbers for one row: the first few, then how many are left.
 * A number that ends like the search term comes first, so a search by tracking
 * number shows the ending that was typed.
 *
 * @param {Object}   props
 * @param {string[]} props.numbers Masked numbers, last four characters visible.
 * @param {string}   props.term    Search term the row answers.
 */
function MaskedTracking({
  numbers,
  term
}) {
  const tail = term.replace(/[^a-z0-9]/gi, '').slice(-4).toUpperCase();
  const searched = number => 4 === tail.length && number.endsWith(tail);
  const shown = [...numbers.filter(searched), ...numbers.filter(number => !searched(number))].slice(0, TRACKING_SHOWN);
  const left = numbers.length - shown.length;
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)(external_ReactJSXRuntime_namespaceObject.Fragment, {
    children: [shown.map((number, index) => /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
      children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
        dir: "ltr",
        children: number
      })
    }, index)), left > 0 && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
      children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("small", {
        children: (0,external_wp_i18n_namespaceObject.sprintf)(/* translators: %s: number of further tracking numbers on the order. */
        (0,external_wp_i18n_namespaceObject._n)('+%s more', '+%s more', left, 'mhm-order-finder'), formatCount(left))
      })
    })]
  });
}

/**
 * Masked search-result list table.
 *
 * Security invariant (PRD 6.4, Faz 0A obligation #6):
 *   - Renders ONLY masked sensitive values returned by the list endpoint.
 *   - Never renders hidden inputs, data-* attributes containing PII (data-label
 *     repeats the column heading for the narrow card layout), or copy
 *     buttons on list rows (quick-copy exists ONLY in the authorized detail
 *     drawer).
 *   - For `address` matches, displays ONLY the field badge ("Address") with no
 *     street or city text.
 *
 * A match names its field only: the value stands in its own column of the same
 * row. Values made of digits and masks are marked `dir="ltr"`, because a
 * right-to-left screen would otherwise print "•••• 4412" as "4412 ••••".
 *
 * The roles are spelled out because the card layout changes the display of the
 * table elements, and some browsers then stop exposing them as a table.
 *
 * @param {Object}   props
 * @param {Array}    props.rows
 * @param {string}   props.term         Search term the rows answer.
 * @param {boolean}  props.busy         Another page of the same search is loading.
 * @param {Function} props.onOpenDetail
 */
function OrderResultsTable({
  rows,
  term,
  busy,
  onOpenDetail
}) {
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
    className: "mhmof-table-wrap",
    "aria-busy": busy,
    children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("table", {
      className: "mhmof-table",
      role: "table",
      children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("thead", {
        role: "rowgroup",
        children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("tr", {
          role: "row",
          children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            role: "columnheader",
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Order', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            role: "columnheader",
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Customer & Company', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            role: "columnheader",
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Masked Contact', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            role: "columnheader",
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Status', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            role: "columnheader",
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Total', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            role: "columnheader",
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Matched By', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            role: "columnheader",
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Actions', 'mhm-order-finder')
          })]
        })
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("tbody", {
        role: "rowgroup",
        children: rows.map(row => /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("tr", {
          role: "row",
          children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("td", {
            role: "cell",
            "data-label": (0,external_wp_i18n_namespaceObject.__)('Order', 'mhm-order-finder'),
            children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("strong", {
              dir: "ltr",
              children: ["#", row.order_number]
            }), row.date_created_display && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("small", {
                children: row.date_created_display
              })
            })]
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("td", {
            role: "cell",
            "data-label": (0,external_wp_i18n_namespaceObject.__)('Customer & Company', 'mhm-order-finder'),
            children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: row.customer_name || '—'
            }), row.company && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("small", {
                children: row.company
              })
            })]
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("td", {
            role: "cell",
            "data-label": (0,external_wp_i18n_namespaceObject.__)('Masked Contact', 'mhm-order-finder'),
            children: [row.masked_phone && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                dir: "ltr",
                children: row.masked_phone
              })
            }), row.masked_email && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                dir: "ltr",
                children: row.masked_email
              })
            }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(MaskedTracking, {
              numbers: row.masked_tracking || [],
              term: term
            })]
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("td", {
            role: "cell",
            "data-label": (0,external_wp_i18n_namespaceObject.__)('Status', 'mhm-order-finder'),
            children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(StatusBadge, {
              tone: statusToTone(row.status),
              children: row.status_label || row.status
            })
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("td", {
            role: "cell",
            className: "mhmof-table__total",
            "data-label": (0,external_wp_i18n_namespaceObject.__)('Total', 'mhm-order-finder'),
            children: row.total_display
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("td", {
            role: "cell",
            "data-label": (0,external_wp_i18n_namespaceObject.__)('Matched By', 'mhm-order-finder'),
            children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("ul", {
              className: "mhmof-matches",
              children: (row.match_summary || []).map(item => /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("li", {
                className: item.exact ? 'mhmof-match-chip mhmof-match-chip--exact' : 'mhmof-match-chip',
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                  children: fieldLabel(item.field)
                }), item.exact && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("span", {
                  children: ["\xB7 ", (0,external_wp_i18n_namespaceObject.__)('exact', 'mhm-order-finder')]
                })]
              }, item.field))
            })
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("td", {
            role: "cell",
            children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
              className: "mhmof-row-actions",
              children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
                type: "button",
                className: "button button-secondary button-small",
                "aria-label": (0,external_wp_i18n_namespaceObject.sprintf)(/* translators: %s: WooCommerce order number. */
                (0,external_wp_i18n_namespaceObject.__)('View details for order #%s', 'mhm-order-finder'), row.order_number),
                onClick: event => onOpenDetail(row.id, event.currentTarget),
                children: (0,external_wp_i18n_namespaceObject.__)('Details', 'mhm-order-finder')
              }), row.edit_url && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("a", {
                className: "button button-link button-small",
                href: row.edit_url,
                children: (0,external_wp_i18n_namespaceObject.__)('Edit in WooCommerce', 'mhm-order-finder')
              })]
            })
          })]
        }, row.id))
      })]
    })
  });
}
;// ./src-react/OrderFinderApp.jsx









const DEBOUNCE_MS = 300;

/**
 * Cursor list of a search that starts on its first page. The list holds the
 * cursor each visited page was requested with; the last entry is the page on
 * screen, so going back means dropping it and requesting the new last one.
 */
const FIRST_PAGE = [null];

/**
 * Why a result page has no rows. The three cases call for different next steps.
 *
 * @param {Object} results
 * @return {string} Translated sentence.
 */
function describeEmptyPage({
  cursors,
  nextCursor,
  tooShort
}) {
  if (tooShort) {
    return (0,external_wp_i18n_namespaceObject.__)('Type at least 3 characters, or an order number.', 'mhm-order-finder');
  }
  return cursors.length > 1 || nextCursor ? (0,external_wp_i18n_namespaceObject.__)('No orders you can view on this page.', 'mhm-order-finder') : (0,external_wp_i18n_namespaceObject.__)('No matching orders found.', 'mhm-order-finder');
}

/**
 * Screen-reader summary of one result page.
 *
 * @param {Object} results
 * @return {string} Translated sentence without customer data.
 */
function describeResults(results) {
  const {
    rows,
    ceilingReached
  } = results;
  const count = 0 === rows.length ? describeEmptyPage(results) : (0,external_wp_i18n_namespaceObject.sprintf)(/* translators: %d: number of matching orders shown on this page. */
  (0,external_wp_i18n_namespaceObject._n)('Showing %d matching order.', 'Showing %d matching orders.', rows.length, 'mhm-order-finder'), rows.length);
  return ceilingReached ? `${count} ${(0,external_wp_i18n_namespaceObject.__)('Only the most recent matches were scanned.', 'mhm-order-finder')}` : count;
}

/**
 * Main Order Finder admin React application.
 *
 * Implements:
 *   - Debounced POST search; a newer search cancels the older one (PRD 13).
 *   - Keyset cursor pagination (previous/next without offset duplicates).
 *   - Accessible aria-live status announcements (PRD 14).
 *   - Strict detail state clearing on drawer close and order switch (Obligation #9).
 *
 * Results and errors carry the term they answer and are shown only while that
 * term is the one in the box. Otherwise the box can name one customer while
 * the rows, and their Details buttons, belong to another.
 *
 * @param {Object} props
 * @param {Object} [props.config]
 */
function OrderFinderApp({
  config = {}
}) {
  const pageSize = Number(config.pageSize) || 25;
  const maxTermLength = Number(config.maxTermLength) || 200;
  const [input, setInput] = (0,external_wp_element_namespaceObject.useState)('');
  const [results, setResults] = (0,external_wp_element_namespaceObject.useState)(null);
  const [failure, setFailure] = (0,external_wp_element_namespaceObject.useState)(null);
  const [loading, setLoading] = (0,external_wp_element_namespaceObject.useState)(false);
  const [backfillPending, setBackfillPending] = (0,external_wp_element_namespaceObject.useState)(Number(config.backfillPending) || 0);
  const [announcement, setAnnouncement] = (0,external_wp_element_namespaceObject.useState)('');

  // Detail drawer state (cleared to null immediately on close or order switch).
  const [activeOrderId, setActiveOrderId] = (0,external_wp_element_namespaceObject.useState)(null);
  const [activeDetail, setActiveDetail] = (0,external_wp_element_namespaceObject.useState)(null);
  const [detailLoading, setDetailLoading] = (0,external_wp_element_namespaceObject.useState)(false);
  const [detailError, setDetailError] = (0,external_wp_element_namespaceObject.useState)(null);
  const debounceRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const searchAbortRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const detailAbortRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const triggerButtonRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const inputRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const term = input.trim();
  const shown = results && results.term === term ? results : null;
  const shownFailure = failure && failure.term === term ? failure : null;
  const waiting = '' !== term && !shown && !shownFailure;
  const cancelSearch = (0,external_wp_element_namespaceObject.useCallback)(() => {
    clearTimeout(debounceRef.current);
    if (searchAbortRef.current) {
      searchAbortRef.current.abort();
      searchAbortRef.current = null;
    }
    setLoading(false);
  }, []);
  const runSearch = (0,external_wp_element_namespaceObject.useCallback)(async (searchTerm, cursors) => {
    cancelSearch();
    if ('' === searchTerm) {
      return;
    }
    const controller = new AbortController();
    searchAbortRef.current = controller;
    setLoading(true);
    setFailure(null);
    setAnnouncement((0,external_wp_i18n_namespaceObject.__)('Searching orders…', 'mhm-order-finder'));
    try {
      const response = await searchOrders({
        term: searchTerm,
        cursor: cursors[cursors.length - 1],
        limit: pageSize,
        signal: controller.signal
      });
      if (controller.signal.aborted) {
        return;
      }
      const meta = response.meta || {};
      const next = {
        term: searchTerm,
        cursors,
        rows: Array.isArray(response.rows) ? response.rows : [],
        nextCursor: response.has_more && response.next_cursor || null,
        ceilingReached: Boolean(response.ceiling_reached),
        tooShort: Boolean(meta.term_too_short)
      };
      setResults(next);
      setAnnouncement(describeResults(next));
      if ('number' === typeof meta.backfill_pending) {
        setBackfillPending(meta.backfill_pending);
      }
    } catch (err) {
      // Ask the signal, not the error: a request cancelled while its body
      // was being read is rejected as "invalid_json", not as AbortError.
      if (controller.signal.aborted) {
        return;
      }
      setFailure({
        term: searchTerm,
        cursors,
        message: err && err.message || (0,external_wp_i18n_namespaceObject.__)('Unable to complete the order search.', 'mhm-order-finder')
      });
      setAnnouncement('');
    } finally {
      if (searchAbortRef.current === controller) {
        setLoading(false);
      }
    }
  }, [cancelSearch, pageSize]);

  // Debounced search whenever the term changes. The request for the previous
  // term is cancelled at once, not when the pause is over.
  (0,external_wp_element_namespaceObject.useEffect)(() => {
    cancelSearch();
    setAnnouncement('');
    if ('' === term) {
      setResults(null);
      setFailure(null);
      return;
    }
    debounceRef.current = setTimeout(() => {
      runSearch(term, FIRST_PAGE);
    }, DEBOUNCE_MS);
  }, [term, cancelSearch, runSearch]);

  // Cancel the pending timer and in-flight requests on unmount.
  (0,external_wp_element_namespaceObject.useEffect)(() => {
    return () => {
      cancelSearch();
      if (detailAbortRef.current) {
        detailAbortRef.current.abort();
      }
    };
  }, [cancelSearch]);
  const handleSubmit = event => {
    event.preventDefault();
    runSearch(term, FIRST_PAGE);
  };
  const handleClear = () => {
    setInput('');
    // The Clear button is about to disappear; do not leave focus on nothing.
    inputRef.current.focus();
  };
  const handleOpenDetail = (0,external_wp_element_namespaceObject.useCallback)(async (orderId, triggerEl) => {
    if (detailAbortRef.current) {
      detailAbortRef.current.abort();
    }
    triggerButtonRef.current = triggerEl || null;

    // Immediately clear any previously loaded order's full PII before fetching.
    setActiveOrderId(orderId);
    setActiveDetail(null);
    setDetailError(null);
    setDetailLoading(true);
    const controller = new AbortController();
    detailAbortRef.current = controller;
    try {
      const data = await fetchOrderDetail(orderId, {
        signal: controller.signal
      });
      if (controller.signal.aborted) {
        return;
      }
      setActiveDetail(data);
    } catch (err) {
      if (controller.signal.aborted) {
        return;
      }
      setDetailError(err && err.message || (0,external_wp_i18n_namespaceObject.__)('Unable to load order details.', 'mhm-order-finder'));
    } finally {
      if (detailAbortRef.current === controller) {
        setDetailLoading(false);
      }
    }
  }, []);
  const handleCloseDetail = (0,external_wp_element_namespaceObject.useCallback)(() => {
    if (detailAbortRef.current) {
      detailAbortRef.current.abort();
    }

    // Obligation #9: wipe full sensitive detail state immediately on close.
    setActiveOrderId(null);
    setActiveDetail(null);
    setDetailError(null);
    setDetailLoading(false);
    const trigger = triggerButtonRef.current;
    (trigger && trigger.isConnected ? trigger : inputRef.current).focus();
  }, []);
  const cursors = shown ? shown.cursors : FIRST_PAGE;
  const hasPages = Boolean(shown && (cursors.length > 1 || shown.nextCursor));
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
    className: "mhmof-root",
    children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
      className: "screen-reader-text",
      "aria-live": "polite",
      role: "status",
      children: announcement
    }), backfillPending > 0 && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(InlineNotice, {
      tone: "info",
      children: (0,external_wp_i18n_namespaceObject.sprintf)(/* translators: %s: number of historical orders remaining in background backfill. */
      (0,external_wp_i18n_namespaceObject._n)('Background indexing is still running for %s historical order. Results may be incomplete until indexing finishes.', 'Background indexing is still running for %s historical orders. Results may be incomplete until indexing finishes.', backfillPending, 'mhm-order-finder'), formatCount(backfillPending))
    }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)(Widget, {
      title: (0,external_wp_i18n_namespaceObject.__)('Search Orders', 'mhm-order-finder'),
      icon: "search",
      children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("form", {
        className: "mhmof-search-form",
        onSubmit: handleSubmit,
        children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
          className: "mhmof-search-field",
          children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("label", {
            htmlFor: "mhmof-search-input",
            children: (0,external_wp_i18n_namespaceObject.__)('Search term', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("input", {
            ref: inputRef,
            id: "mhmof-search-input",
            type: "search",
            value: input,
            maxLength: maxTermLength,
            autoComplete: "off",
            spellCheck: false,
            placeholder: (0,external_wp_i18n_namespaceObject.__)('Phone, email, tracking #, name, company, address, or order #…', 'mhm-order-finder'),
            onChange: event => setInput(event.target.value)
          })]
        }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "submit",
          className: "button button-primary",
          children: loading ? (0,external_wp_i18n_namespaceObject.__)('Searching…', 'mhm-order-finder') : (0,external_wp_i18n_namespaceObject.__)('Search', 'mhm-order-finder')
        }), input && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "button",
          className: "button button-secondary",
          onClick: handleClear,
          children: (0,external_wp_i18n_namespaceObject.__)('Clear', 'mhm-order-finder')
        })]
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
        className: "mhmof-search-hint",
        children: (0,external_wp_i18n_namespaceObject.__)('Sensitive contact values are masked in search results. Open Details on an order to view or copy full contact fields.', 'mhm-order-finder')
      }), shownFailure && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(InlineNotice, {
        tone: "error",
        action: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "button",
          className: "button button-secondary",
          onClick: () => runSearch(shownFailure.term, shownFailure.cursors),
          children: (0,external_wp_i18n_namespaceObject.__)('Try again', 'mhm-order-finder')
        }),
        children: shownFailure.message
      }), shown && shown.ceilingReached && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(InlineNotice, {
        tone: "warning",
        children: (0,external_wp_i18n_namespaceObject.__)('Scanned the 1,000 most recent matching orders. Narrow your search term to locate older orders.', 'mhm-order-finder')
      }), '' === term && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
        className: "mhmof-empty",
        children: (0,external_wp_i18n_namespaceObject.__)('Search by phone, email, name, company, address, tracking number, or order number.', 'mhm-order-finder')
      }), waiting && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
        className: "mhmof-skeleton",
        "aria-hidden": "true",
        children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {}), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {}), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {}), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {})]
      }), shown && 0 === shown.rows.length && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
        className: "mhmof-empty",
        children: describeEmptyPage(shown)
      }), shown && shown.rows.length > 0 && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(OrderResultsTable, {
        rows: shown.rows,
        term: shown.term,
        busy: loading,
        onOpenDetail: handleOpenDetail
      }), hasPages && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("nav", {
        className: "mhmof-pagination",
        "aria-label": (0,external_wp_i18n_namespaceObject.__)('Search results pagination', 'mhm-order-finder'),
        children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "button",
          className: "button button-secondary",
          disabled: cursors.length < 2,
          onClick: () => runSearch(term, cursors.slice(0, -1)),
          children: (0,external_wp_i18n_namespaceObject.__)('Previous page', 'mhm-order-finder')
        }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "button",
          className: "button button-secondary",
          disabled: !shown.nextCursor,
          onClick: () => runSearch(term, [...cursors, shown.nextCursor]),
          children: (0,external_wp_i18n_namespaceObject.__)('Next page', 'mhm-order-finder')
        })]
      })]
    }), activeOrderId && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(OrderDetailDrawer, {
      detail: activeDetail,
      loading: detailLoading,
      error: detailError,
      onClose: handleCloseDetail
    }, activeOrderId)]
  });
}
;// ./src-react/index.js






const mountNode = document.getElementById('mhmorderfinder-app');
if (mountNode) {
  const config = 'undefined' !== typeof window && window.mhmOrderFinderConfig ? window.mhmOrderFinderConfig : {};
  const root = (0,external_wp_element_namespaceObject.createRoot)(mountNode);
  root.render(/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(components_ErrorBoundary, {
    fallback: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(InlineNotice, {
      tone: "error",
      children: (0,external_wp_i18n_namespaceObject.__)('Order Finder encountered an unexpected display error. Reload the page to try again.', 'mhm-order-finder')
    }),
    children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(OrderFinderApp, {
      config: config
    })
  }));
}
/******/ })()
;