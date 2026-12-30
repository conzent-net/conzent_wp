const consentType = {
    gdpr: 'optin',
    ccpa: 'optout',
};
// The WP Consent API answers "yes" to every wp_has_consent() call while no
// consent type is set. So the type is set as soon as this file runs, not with
// the visitor's first choice: a page view before a choice, and every page view
// after one, needs it too. Unknown laws count as opt-in, the stricter answer.
const _cnzWpType = (law) => {
    const type = consentType[law] || 'optin';
    if (window.wp_consent_type === type) return;
    window.wp_consent_type = type;
    document.dispatchEvent(new CustomEvent('wp_consent_type_defined'));
};
const categoryMap = {
    functional: 'preferences',
    analytics: ['statistics','statistics-anonymous'],
    performance: 'functional',
    marketing: 'marketing',
};
const gskEnabled = typeof _gcGsk !== 'undefined' && _gcGsk ? _gcGsk : false;

const _accessConzentCookie = (name) => {
	const conzent_cookies = document.cookie.split(";").reduce((acc, cookieString) => {
		const [key, value] = cookieString.split("=").map((s) => s.trim());
		if (key && value) {
			acc[key] = decodeURIComponent(value);
		}
		return acc;
	}, {});
	return name ? conzent_cookies[name] || false : conzent_cookies;
};
window._getCnzConsent = function () {
    
    const cookieConsent = {
      activeLaw: "",
      categories: ['necessary','analytics','marketing','functional','preferences','performance','unclassified'],
      isUserActionCompleted: false,
      consentID: "",
      languageCode: ""
    };
		
    try {
        // Read here, not once at load: the consent script may arrive after this file.
        const cnz = window.conzent;
        cookieConsent.activeLaw = cnz._Store._bannerConfig.default_laws;
        cookieConsent.categories.forEach(category => {
              cookieConsent.categories[category] = _checkCookieCat(category) === "yes";   
         });
  
        cookieConsent.isUserActionCompleted = _consentExists("conzentConsent");
        cookieConsent.consentID = _accessConzentCookie("conzent_id") || "";
        cookieConsent.languageCode = cnz._Store._bannerConfig.currentLang || "";
    } catch (e) {}
    return cookieConsent;
};
function _consentExists(cookieName){
    if(document.cookie.indexOf(cookieName) > -1){
        return true;
    }
    return false;
}
function _checkCookieCat(field){

	var _preferences_val = _accessConzentCookie("conzentConsentPrefs"),
	 _preferences_item;

	 try {
		_preferences_item = JSON.parse(_preferences_val);
	 } catch (e) {
		_preferences_item = null;
	 }

	 if(_preferences_item){

		return _preferences_item.includes(field)? 'yes' : "";

	 }

	 return "";

}
document.addEventListener("conzentck_consent_update", function (e) {

    const consentData = _getCnzConsent();
    const categories = consentData.categories;
    // The browser's opt-out signal (Global Privacy Control) stores no choice,
    // so what it leaves on comes with the event, not from the cookie.
    const signal = e && e.detail && e.detail.gpc === true ? e.detail : null;

    if (signal) {
        Object.keys(categoryMap).forEach((key) => {
            categories[key] = signal[key === 'marketing' ? 'advertisement' : key] === true;
        });
    }

    if (!signal && (consentData.isUserActionCompleted === false) && gskEnabled && !Object.values(categories).slice(1).includes(true)) {
        return;
    }
    _cnzWpType(consentData.activeLaw);
    _cnzWpCategories(categories);
});

function _cnzWpCategories(categories) {
    if (typeof wp_set_consent !== 'function') return;
    Object.entries(categoryMap).forEach(([key, target]) => {
        const status = categories[key] === true ? 'allow' : 'deny';
        [].concat(target).forEach((el) => wp_set_consent(el, status));
    });
}

// A page view without a click: tell the WP Consent API what already holds. A
// stored choice is passed on again (it may date from before this plugin, or
// from another site that shares it), and so is consent granted because the
// banner is not shown to this visitor. While the visitor has yet to choose,
// nothing is written: the consent type alone answers "no" on an opt-in site.
function _cnzWpPageLoad(triesLeft) {
    const api = window.Conzent;
    const ready = api && typeof api.getConsent === 'function' && window.conzent && window.conzent._Store;
    if (ready) {
        const consentData = _getCnzConsent();
        _cnzWpType(consentData.activeLaw);
        if (consentData.isUserActionCompleted) {
            _cnzWpCategories(consentData.categories);
            return;
        }
        const now = api.getConsent();
        if (Object.keys(categoryMap).some((key) => now[key] === true)) {
            _cnzWpCategories(now);
            return;
        }
    }
    // The consent script, or its answer on the visitor's country, may come late.
    if (triesLeft > 0) {
        setTimeout(() => _cnzWpPageLoad(triesLeft - 1), 500);
    }
}

// Only where the consent script is on the page: without it nobody could ever
// give the consent that an opt-in type asks for.
if (document.querySelector('script[data-key][src*="/c/consent.js"]')) {
    _cnzWpType('');
    if (document.readyState === 'complete') {
        _cnzWpPageLoad(20);
    } else {
        window.addEventListener('load', () => _cnzWpPageLoad(20));
    }
}

window.addEventListener("load", function() {
	var conzent_id = _accessConzentCookie('conzent_id');
	if(document.querySelector("#conzentId")){
		if(conzent_id){
			document.querySelector("#conzentId").textContent = conzent_id;
		}
		else{
			document.querySelector("#conzentId").textContent = "Not found";
		}
	}
	
});
