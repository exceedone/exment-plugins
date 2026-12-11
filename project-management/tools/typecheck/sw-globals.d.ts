// The service worker of ExmentPM (resources/pwa/sw.js), for the type check only.
// PortalPwa::worker() writes `var CFG = {...};` before the file.
declare var CFG: {
    scope: string;
    offline: string;
    icons: string[];
    assets: string[];
    version: string;
    /** the title of a Web Push notice that came without one */
    name: string;
};

// The lib types `self` as WorkerGlobalScope; in this file it is the service worker's scope.
interface WorkerGlobalScope {
    readonly registration: ServiceWorkerRegistration;
    readonly clients: Clients;
    addEventListener<K extends keyof ServiceWorkerGlobalScopeEventMap>(type: K, listener: (this: ServiceWorkerGlobalScope, ev: ServiceWorkerGlobalScopeEventMap[K]) => any, options?: boolean | AddEventListenerOptions): void;
}
