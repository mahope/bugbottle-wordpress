/**
 * Mounts the panel. Printed after the bugbottle bundle, and after the
 * screenshot renderer when that is on, with `defer` on all of them. It reads
 * its settings from `window.bugbottleConfig`, which `class-assets.php` prints
 * inline just before it.
 */
(function () {
	var config = window.bugbottleConfig;
	if (!config) return;
	var api = window.bugbottle;
	if (!api || typeof api.mount !== "function") return;
	api.initConsoleBuffer();
	var headers = config.nonce ? { "X-WP-Nonce": config.nonce } : {};
	// Clicks, navigations, submits: the timeline that turns "it broke"
	// into something reproducible. Older bundles do not have it.
	if (config.breadcrumbs && typeof api.initBreadcrumbs === "function") api.initBreadcrumbs();
	// Which call failed and how long it took. Never a body, never a header.
	// The endpoint is passed so the panel does not log its own POST.
	if (config.network && typeof api.initNetwork === "function") {
		api.initNetwork({ endpoint: config.endpoint });
	}
	// How the page performed, and the names of the keys the browser had
	// stored. Never a stored value, and never a cookie value at all.
	if (config.perf && typeof api.initPerf === "function") api.initPerf();
	var options = {
		endpoint: config.endpoint,
		headers: headers,
		locale: api.resolveLocale(config.locale),
		theme: config.theme,
		brand: config.brand,
		credentials: "same-origin"
	};
	if (config.extra && Object.keys(config.extra).length > 0) options.extra = config.extra;
	if (config.trigger) options.trigger = config.trigger;
	// false is meaningful here, so the option is always set.
	options.shortcut = config.shortcut;
	if (config.openOnError) options.openOnError = true;
	// How to reach the reporter, when the site asked for it. false is the
	// default in the library, so the option is only set when it is wanted.
	if (config.contact) options.contact = config.contact;
	if (config.scrub) options.scrub = api.scrubReport;
	// The key is in the page source for anyone who looks. That is the honest
	// shape of signing from a browser: it raises the cost of posting junk to
	// the endpoint, and it authenticates nobody.
	// One signer for both ways out: the panel signs what it sends now, and
	// the queue below signs what it delivers later.
	var signer = null;
	if (config.signKey && typeof api.createSigner === "function") {
		signer = api.createSigner({ key: config.signKey });
		options.sign = signer;
	}
	// The gesture a phone has instead of a keyboard shortcut. On iOS nothing
	// arrives until the page has called requestShakePermission() from a
	// button somebody pressed. That button belongs to the theme, not to us.
	if (config.shake) options.shake = api.onShake;
	// The renderer is its own script and is only on the page when the
	// setting is on. Handing it in is what makes the panel offer a
	// picture at all — and, because this build already hands the
	// annotator in, what puts "Edit picture" under the preview.
	if (config.screenshot && window.bugbottleScreenshot) {
		options.screenshot = window.bugbottleScreenshot.htmlToImage;
	}
	// The nonce, when there is one, travels with a queued report too: it is
	// delivered by the queue rather than by the panel, on a later page load.
	if (config.queue && typeof api.createQueue === "function") {
		var queueOptions = { endpoint: config.endpoint, headers: headers };
		// The queue POSTs a finished body with a fetch of its own, so on a
		// site with signing keys a report that waited out an outage would
		// otherwise arrive without X-Bugbottle-Signature and be refused with
		// 401 — exactly the report the queue exists to save. Since bugbottle
		// 1.0.0 the queue takes the signer directly and signs the bytes at
		// delivery, once per attempt, which is also what gives the signature
		// a timestamp inside the skew window. Signing at enqueue would be
		// stale by the time it arrives. The plugin used to do this with a
		// `fetch` wrapper of its own; the library does it now.
		if (signer) queueOptions.sign = signer;
		options.queue = api.createQueue(queueOptions);
	}
	// mount(), not mountBugbottle() from a module: this build is the one
	// that carries the annotator, and its mount() is what hands it in.
	api.mount(options);
})();
