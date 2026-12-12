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
;// ./vendor/mhm/ui-core/src-react/components/Notice.jsx

/**
 * An inline admin notice in WordPress's own notice shape.
 *
 * @param {Object}   props
 * @param {string}   [props.tone]         success | warning | error | info.
 * @param {*}        props.children       Translated message.
 * @param {Function} [props.onDismiss]    When given, a dismiss button is rendered.
 * @param {string}   [props.dismissLabel] Accessible label for the dismiss button.
 */
function Notice({
  tone = 'info',
  children,
  onDismiss,
  dismissLabel
}) {
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
    className: `notice notice-${tone} mhmui-notice mhmui-notice--${tone}`,
    role: "status",
    children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
      children: children
    }), onDismiss && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
      type: "button",
      className: "notice-dismiss",
      onClick: onDismiss,
      children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
        className: "screen-reader-text",
        children: dismissLabel ?? ''
      })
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
      return (0,external_wp_i18n_namespaceObject.__)('Order #', 'mhm-order-finder');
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






/**
 * Copy a full value shown in the authorized detail drawer and announce success
 * WITHOUT repeating the copied sensitive string in the status message (PRD 6.4).
 *
 * @param {string}   value        Full value to copy.
 * @param {string}   announcement Safe screen-reader/visual message without PII.
 * @param {Function} onAnnounce   Callback to push message into aria-live region.
 */

async function copySafely(value, announcement, onAnnounce) {
  try {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(value);
      onAnnounce(announcement);
      return;
    }
  } catch (_err) {
    // Fall through to failure notice below.
  }
  onAnnounce((0,external_wp_i18n_namespaceObject.__)('Clipboard access was denied by the browser.', 'mhm-order-finder'));
}

/**
 * Format an allowlisted structured address object into a readable line.
 *
 * @param {Object|null} addr
 * @return {string} Formatted address or empty string.
 */
function formatAddress(addr) {
  if (!addr) {
    return '';
  }
  return [addr.address_1, addr.address_2, addr.city, addr.state, addr.postcode, addr.country].filter(Boolean).join(', ');
}

/**
 * Accessible slide-over order detail drawer.
 *
 * Security & a11y invariants (PRD 6.4, 14; Faz 0A obligation #9):
 *   - Focus moves into the dialog on open; Escape or Close restores focus to
 *     the triggering row button.
 *   - Closing clears all full sensitive order data from parent state
 *     immediately; unmounted drawer leaves zero full PII in the DOM.
 *   - Quick-copy buttons exist ONLY here on displayed, authorized values, and
 *     announcements never repeat the copied value.
 *
 * @param {Object}      props
 * @param {number|null} props.orderId
 * @param {Object|null} props.detail
 * @param {boolean}     props.loading
 * @param {string|null} props.error
 * @param {Function}    props.onClose
 * @param {Function}    props.onAnnounce
 */
function OrderDetailDrawer({
  orderId,
  detail,
  loading,
  error,
  onClose,
  onAnnounce
}) {
  const dialogRef = (0,external_wp_element_namespaceObject.useRef)(null);
  (0,external_wp_element_namespaceObject.useEffect)(() => {
    if (!orderId) {
      return undefined;
    }
    if (dialogRef.current) {
      dialogRef.current.focus();
    }
    const onKeyDown = event => {
      if ('Escape' === event.key) {
        event.preventDefault();
        onClose();
      }
    };
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [orderId, onClose]);
  if (!orderId) {
    return null;
  }
  const billingLine = formatAddress(detail ? detail.billing_address : null);
  const shippingLine = formatAddress(detail ? detail.shipping_address : null);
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
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
        className: "mhmof-drawer__body",
        children: [loading && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
          children: (0,external_wp_i18n_namespaceObject.__)('Loading order details…', 'mhm-order-finder')
        }), error && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(Notice, {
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
                  children: (0,external_wp_i18n_namespaceObject.__)('Total', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dd", {
                  children: [detail.total, " ", detail.currency]
                })]
              }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Items', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dd", {
                  children: detail.items_count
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
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Phone', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dd", {
                  children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                    children: detail.phone
                  }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
                    type: "button",
                    className: "button button-small",
                    onClick: () => copySafely(detail.phone, (0,external_wp_i18n_namespaceObject.__)('Phone number copied to clipboard.', 'mhm-order-finder'), onAnnounce),
                    children: (0,external_wp_i18n_namespaceObject.__)('Copy phone', 'mhm-order-finder')
                  })]
                })]
              }), detail.email && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: (0,external_wp_i18n_namespaceObject.__)('Email', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dd", {
                  children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                    children: detail.email
                  }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
                    type: "button",
                    className: "button button-small",
                    onClick: () => copySafely(detail.email, (0,external_wp_i18n_namespaceObject.__)('Email address copied to clipboard.', 'mhm-order-finder'), onAnnounce),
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
                className: "mhmof-dl__row",
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("dt", {
                  children: item.provider || (0,external_wp_i18n_namespaceObject.__)('Carrier', 'mhm-order-finder')
                }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("dd", {
                  children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                    children: item.number
                  }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
                    type: "button",
                    className: "button button-small",
                    onClick: () => copySafely(item.number, (0,external_wp_i18n_namespaceObject.__)('Tracking number copied to clipboard.', 'mhm-order-finder'), onAnnounce),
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




/**
 * Masked search-result list table.
 *
 * Security invariant (PRD 6.4, Faz 0A obligation #6):
 *   - Renders ONLY masked sensitive values returned by the list endpoint.
 *   - Never renders hidden inputs, data-* attributes containing PII, or copy
 *     buttons on list rows (quick-copy exists ONLY in the authorized detail
 *     drawer).
 *   - For `address` matches, displays ONLY the field badge ("Address") with no
 *     street or city text.
 *
 * @param {Object}   props
 * @param {Array}    props.rows
 * @param {Function} props.onOpenDetail
 */

function OrderResultsTable({
  rows,
  onOpenDetail
}) {
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
    className: "mhmof-table-wrap",
    children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("table", {
      className: "mhmof-table",
      children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("thead", {
        children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("tr", {
          children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Order', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Customer & Company', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Masked Contact', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Status', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Total', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Matched By', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("th", {
            scope: "col",
            children: (0,external_wp_i18n_namespaceObject.__)('Actions', 'mhm-order-finder')
          })]
        })
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("tbody", {
        children: rows.map(row => /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("tr", {
          children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("td", {
            children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("strong", {
              children: ["#", row.order_number]
            }), row.date_created_gmt && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("small", {
                children: row.date_created_gmt.slice(0, 10)
              })
            })]
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("td", {
            children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: row.customer_name || '—'
            }), row.company && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("small", {
                children: row.company
              })
            })]
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("td", {
            children: [row.masked_phone && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: row.masked_phone
            }), row.masked_email && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: row.masked_email
            }), Array.isArray(row.masked_tracking) && row.masked_tracking.length > 0 && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
              children: row.masked_tracking.join(', ')
            })]
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("td", {
            children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(StatusBadge, {
              tone: statusToTone(row.status),
              children: row.status_label || row.status
            })
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("td", {
            children: [row.total, " ", row.currency]
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("td", {
            children: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("ul", {
              className: "mhmof-matches",
              children: (row.match_summary || []).map(item => /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("li", {
                className: item.exact ? 'mhmof-match-chip mhmof-match-chip--exact' : 'mhmof-match-chip',
                children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("span", {
                  children: fieldLabel(item.field)
                }), item.display && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("span", {
                  children: [": ", item.display]
                })]
              }, item.field))
            })
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("td", {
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
 * Main Order Finder admin React application.
 *
 * Implements:
 *   - Debounced POST search with AbortController stale-response cancellation (PRD 13).
 *   - Keyset cursor pagination stack (previous/next without offset duplicates).
 *   - Accessible aria-live status announcements (PRD 14).
 *   - Strict detail state clearing on drawer close and order switch (Obligation #9).
 *
 * @param {Object} props
 * @param {Object} [props.config]
 */
function OrderFinderApp({
  config = {}
}) {
  const pageSize = Number(config.pageSize) || 25;
  const maxTermLength = Number(config.maxTermLength) || 200;
  const [term, setTerm] = (0,external_wp_element_namespaceObject.useState)('');
  const [rows, setRows] = (0,external_wp_element_namespaceObject.useState)([]);
  const [hasSearched, setHasSearched] = (0,external_wp_element_namespaceObject.useState)(false);
  const [loading, setLoading] = (0,external_wp_element_namespaceObject.useState)(false);
  const [error, setError] = (0,external_wp_element_namespaceObject.useState)(null);
  const [nextCursor, setNextCursor] = (0,external_wp_element_namespaceObject.useState)(null);
  const [hasMore, setHasMore] = (0,external_wp_element_namespaceObject.useState)(false);
  const [ceilingReached, setCeilingReached] = (0,external_wp_element_namespaceObject.useState)(false);
  const [cursorStack, setCursorStack] = (0,external_wp_element_namespaceObject.useState)([]);
  const [backfillPending, setBackfillPending] = (0,external_wp_element_namespaceObject.useState)(Number(config.backfillPending) || 0);
  const [announcement, setAnnouncement] = (0,external_wp_element_namespaceObject.useState)('');

  // Detail drawer state (cleared to null immediately on close or order switch).
  const [activeOrderId, setActiveOrderId] = (0,external_wp_element_namespaceObject.useState)(null);
  const [activeDetail, setActiveDetail] = (0,external_wp_element_namespaceObject.useState)(null);
  const [detailLoading, setDetailLoading] = (0,external_wp_element_namespaceObject.useState)(false);
  const [detailError, setDetailError] = (0,external_wp_element_namespaceObject.useState)(null);
  const searchAbortRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const detailAbortRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const triggerButtonRef = (0,external_wp_element_namespaceObject.useRef)(null);
  const runSearch = (0,external_wp_element_namespaceObject.useCallback)(async (searchTerm, cursor = null, stack = []) => {
    if (searchAbortRef.current) {
      searchAbortRef.current.abort();
    }
    const trimmed = searchTerm.trim();
    if ('' === trimmed) {
      setRows([]);
      setHasSearched(false);
      setLoading(false);
      setError(null);
      setNextCursor(null);
      setHasMore(false);
      setCeilingReached(false);
      setCursorStack([]);
      return;
    }
    const controller = new AbortController();
    searchAbortRef.current = controller;
    setLoading(true);
    setError(null);
    setAnnouncement((0,external_wp_i18n_namespaceObject.__)('Searching orders…', 'mhm-order-finder'));
    try {
      const result = await searchOrders({
        term: trimmed,
        cursor,
        limit: pageSize,
        signal: controller.signal
      });
      if (controller.signal.aborted) {
        return;
      }
      const found = Array.isArray(result.rows) ? result.rows : [];
      setRows(found);
      setHasSearched(true);
      setNextCursor(result.next_cursor || null);
      setHasMore(Boolean(result.has_more));
      setCeilingReached(Boolean(result.ceiling_reached));
      setCursorStack(stack);
      if (result.meta && 'number' === typeof result.meta.backfill_pending) {
        setBackfillPending(result.meta.backfill_pending);
      }
      setAnnouncement(found.length === 0 ? (0,external_wp_i18n_namespaceObject.__)('No matching orders found.', 'mhm-order-finder') : (0,external_wp_i18n_namespaceObject.sprintf)(/* translators: %d: number of matching orders shown on this page. */
      (0,external_wp_i18n_namespaceObject.__)('Showing %d matching orders.', 'mhm-order-finder'), found.length));
    } catch (err) {
      if (err && 'AbortError' === err.name) {
        return;
      }
      const message = err && err.message ? err.message : (0,external_wp_i18n_namespaceObject.__)('Unable to complete the order search.', 'mhm-order-finder');
      setError(message);
      setAnnouncement(message);
    } finally {
      if (searchAbortRef.current === controller) {
        setLoading(false);
      }
    }
  }, [pageSize]);

  // Debounced search whenever the user types.
  (0,external_wp_element_namespaceObject.useEffect)(() => {
    const timer = setTimeout(() => {
      runSearch(term, null, []);
    }, DEBOUNCE_MS);
    return () => clearTimeout(timer);
  }, [term, runSearch]);

  // Cancel in-flight requests on unmount.
  (0,external_wp_element_namespaceObject.useEffect)(() => {
    return () => {
      if (searchAbortRef.current) {
        searchAbortRef.current.abort();
      }
      if (detailAbortRef.current) {
        detailAbortRef.current.abort();
      }
    };
  }, []);
  const handleSubmit = event => {
    event.preventDefault();
    runSearch(term, null, []);
  };
  const handleNextPage = () => {
    if (!hasMore || !nextCursor) {
      return;
    }
    const currentCursor = cursorStack.length > 0 ? cursorStack[cursorStack.length - 1] : null;
    runSearch(term, nextCursor, [...cursorStack, currentCursor]);
  };
  const handlePreviousPage = () => {
    if (cursorStack.length === 0) {
      return;
    }
    const prevCursor = cursorStack[cursorStack.length - 1];
    const nextStack = cursorStack.slice(0, -1);
    runSearch(term, prevCursor, nextStack);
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
      if (err && 'AbortError' === err.name) {
        return;
      }
      setDetailError(err && err.message ? err.message : (0,external_wp_i18n_namespaceObject.__)('Unable to load order details.', 'mhm-order-finder'));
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
    if (triggerButtonRef.current && triggerButtonRef.current.focus) {
      triggerButtonRef.current.focus();
    }
  }, []);
  return /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("div", {
    className: "mhmof-root",
    children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("header", {
      className: "mhmof-header",
      children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("h1", {
        children: (0,external_wp_i18n_namespaceObject.__)('Order Finder', 'mhm-order-finder')
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
        className: "mhmof-header__desc",
        children: (0,external_wp_i18n_namespaceObject.__)('Find WooCommerce orders by order number, AST tracking code, phone, email, customer name, company, or address.', 'mhm-order-finder')
      })]
    }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("div", {
      className: "screen-reader-text",
      "aria-live": "polite",
      role: "status",
      children: announcement
    }), backfillPending > 0 && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(Notice, {
      tone: "info",
      children: (0,external_wp_i18n_namespaceObject.sprintf)(/* translators: %d: number of historical orders remaining in background backfill. */
      (0,external_wp_i18n_namespaceObject.__)('Background indexing is still running for %d historical orders. Results may be incomplete until indexing finishes.', 'mhm-order-finder'), backfillPending)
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
            id: "mhmof-search-input",
            type: "search",
            value: term,
            maxLength: maxTermLength,
            placeholder: (0,external_wp_i18n_namespaceObject.__)('Phone, email, tracking #, name, company, address, or order #…', 'mhm-order-finder'),
            onChange: event => setTerm(event.target.value)
          })]
        }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "submit",
          className: "button button-primary",
          disabled: loading,
          children: loading ? (0,external_wp_i18n_namespaceObject.__)('Searching…', 'mhm-order-finder') : (0,external_wp_i18n_namespaceObject.__)('Search', 'mhm-order-finder')
        }), term && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
          type: "button",
          className: "button button-secondary",
          onClick: () => setTerm(''),
          children: (0,external_wp_i18n_namespaceObject.__)('Clear', 'mhm-order-finder')
        })]
      }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
        className: "mhmof-search-hint",
        children: (0,external_wp_i18n_namespaceObject.__)('Sensitive contact values are masked in search results. Open Details on an order to view or copy full contact fields.', 'mhm-order-finder')
      }), error && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(Notice, {
        tone: "error",
        children: error
      }), ceilingReached && !hasMore && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(Notice, {
        tone: "warning",
        children: (0,external_wp_i18n_namespaceObject.__)('Scanned the 1,000 most recent matching orders. Narrow your search term to locate older orders.', 'mhm-order-finder')
      }), !loading && hasSearched && rows.length === 0 && !error && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("p", {
        className: "mhmof-empty",
        children: (0,external_wp_i18n_namespaceObject.__)('No matching orders found.', 'mhm-order-finder')
      }), rows.length > 0 && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)(external_ReactJSXRuntime_namespaceObject.Fragment, {
        children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(OrderResultsTable, {
          rows: rows,
          onOpenDetail: handleOpenDetail
        }), (cursorStack.length > 0 || hasMore) && /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsxs)("nav", {
          className: "mhmof-pagination",
          "aria-label": (0,external_wp_i18n_namespaceObject.__)('Search results pagination', 'mhm-order-finder'),
          children: [/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
            type: "button",
            className: "button button-secondary",
            disabled: loading || cursorStack.length === 0,
            onClick: handlePreviousPage,
            children: (0,external_wp_i18n_namespaceObject.__)('Previous page', 'mhm-order-finder')
          }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)("button", {
            type: "button",
            className: "button button-secondary",
            disabled: loading || !hasMore || !nextCursor,
            onClick: handleNextPage,
            children: (0,external_wp_i18n_namespaceObject.__)('Next page', 'mhm-order-finder')
          })]
        })]
      })]
    }), /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(OrderDetailDrawer, {
      orderId: activeOrderId,
      detail: activeDetail,
      loading: detailLoading,
      error: detailError,
      onClose: handleCloseDetail,
      onAnnounce: setAnnouncement
    })]
  });
}
;// ./src-react/index.js






const mountNode = document.getElementById('mhmorderfinder-app');
if (mountNode) {
  const config = 'undefined' !== typeof window && window.mhmOrderFinderConfig ? window.mhmOrderFinderConfig : {};
  const root = (0,external_wp_element_namespaceObject.createRoot)(mountNode);
  root.render(/*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(components_ErrorBoundary, {
    fallback: /*#__PURE__*/(0,external_ReactJSXRuntime_namespaceObject.jsx)(Notice, {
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