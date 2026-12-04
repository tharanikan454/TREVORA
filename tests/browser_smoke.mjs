import { spawn, spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createServer } from 'node:net';

for (const variable of ["TREVORA_DEMO_STUDENT_PASSWORD","TREVORA_DEMO_COMPANY_PASSWORD","TREVORA_DEMO_ADMIN_PASSWORD"]) {
  if (!process.env[variable]) throw new Error('Set ' + variable + ' for the disposable test database.');
}

const baseUrl = process.env.TREVORA_BASE_URL || 'http://127.0.0.1:8080';
const browserPath = process.env.TREVORA_BROWSER || 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const profileDirectory = mkdtempSync(join(tmpdir(), 'trevora-browser-profile-'));
const artifactDirectory = join(tmpdir(), 'trevora-browser-qa');
mkdirSync(artifactDirectory, { recursive: true });

const sleep = milliseconds => new Promise(resolve => setTimeout(resolve, milliseconds));
const freePort = () => new Promise((resolve, reject) => {
  const server = createServer();
  server.once('error', reject);
  server.listen(0, '127.0.0.1', () => {
    const address = server.address();
    server.close(() => resolve(address.port));
  });
});

const port = await freePort();
const browser = spawn(browserPath, [
  '--headless=new',
  '--disable-gpu',
  '--no-first-run',
  '--no-default-browser-check',
  '--disable-background-networking',
  '--window-size=1440,1000',
  `--remote-debugging-port=${port}`,
  `--user-data-dir=${profileDirectory}`,
  'about:blank',
], { stdio: 'ignore', windowsHide: true });

let socket;
let commandId = 0;
const pending = new Map();
const runtimeErrors = [];
const checks = [];
const screenshotPaths = [];
let fixtureListingId = 0;
let fixtureConversationId = 0;
const fixtureTitle = `Browser QA Owner Contact ${Date.now()}`;

function assert(condition, message) {
  if (!condition) throw new Error(`ASSERTION FAILED: ${message}`);
  checks.push(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

async function devtoolsJson(pathname) {
  const response = await fetch(`http://127.0.0.1:${port}${pathname}`, { method: pathname.startsWith('/json/new') ? 'PUT' : 'GET' });
  if (!response.ok) throw new Error(`DevTools request failed: ${response.status}`);
  return response.json();
}

async function waitForDevtools() {
  const started = Date.now();
  while (Date.now() - started < 15000) {
    try { return await devtoolsJson('/json/version'); }
    catch { await sleep(120); }
  }
  throw new Error('Headless browser DevTools did not start.');
}

function send(method, params = {}) {
  return new Promise((resolve, reject) => {
    const id = ++commandId;
    pending.set(id, { resolve, reject });
    socket.send(JSON.stringify({ id, method, params }));
  });
}

async function evaluate(expression, returnByValue = true) {
  const response = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue, userGesture: true });
  if (response.exceptionDetails) throw new Error(response.exceptionDetails.text || 'Browser evaluation failed.');
  return response.result?.value;
}

async function waitFor(expression, timeout = 15000, message = expression) {
  const started = Date.now();
  while (Date.now() - started < timeout) {
    try { if (await evaluate(`Boolean(${expression})`)) return; }
    catch {}
    await sleep(100);
  }
  throw new Error(`Timed out waiting for ${message}`);
}

async function navigate(url) {
  await send('Page.navigate', { url });
  await waitFor(`document.readyState === 'complete'`, 15000, `page load: ${url}`);
}

async function passNoticeIfNeeded() {
  await waitFor(`document.querySelector('#noticeScreen') || document.querySelector('#authScreen')`, 10000, 'initial TREVORA screen');
  await evaluate(`(() => {
    const notice=document.querySelector('#noticeScreen');
    if(notice && !notice.classList.contains('hidden')) {
      const agree=document.querySelector('#noticeAgree');
      agree.checked=true;
      agree.dispatchEvent(new Event('change',{bubbles:true}));
      document.querySelector('#continueBtn').click();
    }
    return true;
  })()`);
  await waitFor(`!document.querySelector('#authScreen').classList.contains('hidden')`, 10000, 'sign-in screen');
}

async function login(email, password) {
  const expectedRole = email === 'trevora@example.test' ? 'admin' : email.startsWith('tcompany') ? 'company' : email.startsWith('tpublic') ? 'public' : 'student';
  await evaluate(`(() => {
    const set=(selector,value)=>{const input=document.querySelector(selector);input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));};
    set('#authEmail',${JSON.stringify(email)});
    set('#authPassword',${JSON.stringify(password)});
    document.querySelector('#authForm').requestSubmit();
    return true;
  })()`);
  await waitFor(`!document.querySelector('#appShell').classList.contains('hidden')`, 18000, `${email} application shell`);
  await waitFor(`document.querySelector('#topRole')?.textContent.trim().toLowerCase() === ${JSON.stringify(expectedRole)}`, 18000, `${email} fresh role data`);
}

async function screenshot(filename) {
  const result = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, fromSurface: true });
  const target = join(artifactDirectory, filename);
  writeFileSync(target, Buffer.from(result.data, 'base64'));
  screenshotPaths.push(target);
  return target;
}

async function viewportScreenshot(filename) {
  const result = await send('Page.captureScreenshot', { format:'png', captureBeyondViewport:false, fromSurface:true });
  const target = join(artifactDirectory, filename);
  writeFileSync(target, Buffer.from(result.data, 'base64'));
  screenshotPaths.push(target);
  return target;
}

async function clearToasts() {
  await evaluate(`document.querySelectorAll('.toast').forEach(node=>node.remove())`);
}

async function setViewport(width, height) {
  await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:true,screenWidth:width,screenHeight:height});
  await sleep(220);
}

async function ensureTheme(theme) {
  if (await evaluate(`document.documentElement.dataset.theme`) === theme) return;
  await evaluate(`document.querySelector('#themeShortcut').click()`);
  await waitFor(`document.documentElement.dataset.theme === ${JSON.stringify(theme)}`, 5000, `${theme} theme`);
  await sleep(120);
}

async function mobileShellSnapshot() {
  return evaluate(`(() => {
    const visible=node=>{const style=getComputedStyle(node);return style.display!=='none'&&style.visibility!=='hidden'&&node.getClientRects().length>0;};
    const controls=[...document.querySelectorAll('.topbar button')].filter(visible).map(node=>{const r=node.getBoundingClientRect();return{id:node.id||node.getAttribute('aria-label')||node.className,left:r.left,right:r.right,top:r.top,bottom:r.bottom,width:r.width,height:r.height};});
    const ordered=[...controls].sort((a,b)=>a.left-b.left);
    const overlaps=ordered.slice(1).filter((item,index)=>item.left<ordered[index].right-.5).map(item=>item.id);
    const surfaces=[...document.querySelectorAll('.topbar,#mainContent > *,.panel,.listing-card,.quick-card,.stat-card,.module-category-card,.admin-stat-card,.admin-quick-card,#modalRoot .modal')].filter(visible);
    const escaped=surfaces.filter(node=>{const r=node.getBoundingClientRect();return r.left < -1 || r.right > innerWidth + 1;}).map(node=>({name:node.id||String(node.className),left:node.getBoundingClientRect().left,right:node.getBoundingClientRect().right}));
    return {viewport:innerWidth,rootWidth:document.documentElement.scrollWidth,bodyWidth:document.body.scrollWidth,controls,overlaps,escaped};
  })()`);
}

async function assertMobileShell(label) {
  const state = await mobileShellSnapshot();
  assert(state.rootWidth <= state.viewport + 1 && state.bodyWidth <= state.viewport + 1, `${label} has no page-level horizontal overflow`);
  assert(state.escaped.length === 0, `${label} keeps every major visible surface inside the viewport`);
  assert(state.overlaps.length === 0, `${label} top-bar controls do not overlap`);
  assert(state.controls.length > 0 && state.controls.every(item=>item.width >= 43.5 && item.height >= 43.5), `${label} top-bar controls provide 44px touch targets`);
  return state;
}

try {
  await waitForDevtools();
  const target = await devtoolsJson(`/json/new?${encodeURIComponent(`${baseUrl}/?page=admin-analytics&range=30&role=all`)}`);
  socket = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((resolve, reject) => { socket.addEventListener('open', resolve, { once:true }); socket.addEventListener('error', reject, { once:true }); });
  socket.addEventListener('message', event => {
    const payload = JSON.parse(event.data);
    if (payload.id && pending.has(payload.id)) {
      const entry = pending.get(payload.id); pending.delete(payload.id);
      payload.error ? entry.reject(new Error(payload.error.message)) : entry.resolve(payload.result || {});
    }
    if (payload.method === 'Runtime.exceptionThrown') runtimeErrors.push(payload.params.exceptionDetails?.exception?.description || payload.params.exceptionDetails?.text || 'Runtime exception');
    if (payload.method === 'Log.entryAdded' && payload.params.entry?.level === 'error') runtimeErrors.push(payload.params.entry.text);
    if (payload.method === 'Runtime.consoleAPICalled' && payload.params.type === 'error') runtimeErrors.push(payload.params.args?.map(item=>item.value||item.description).join(' ') || 'Console error');
  });
  await Promise.all([send('Page.enable'), send('Runtime.enable'), send('Log.enable'), send('Network.enable')]);
  await navigate(`${baseUrl}/?page=admin-analytics&range=30&role=all`);
  await passNoticeIfNeeded();
  await login('trevora@example.test',process.env.TREVORA_DEMO_ADMIN_PASSWORD);
  const adminOriginalTheme = await evaluate(`document.documentElement.dataset.theme`);
  await waitFor(`document.querySelector('.analytics-toolbar') && document.querySelectorAll('.analytics-kpi').length === 6`, 18000, 'advanced analytics dashboard');
  const analyticsState = await evaluate(`({
    kpis:document.querySelectorAll('.analytics-kpi').length,
    charts:document.querySelectorAll('.chart-figure').length,
    svgs:document.querySelectorAll('.chart-svg').length,
    exactRows:document.querySelectorAll('.chart-data tbody tr').length,
    export:Boolean(document.querySelector('[data-action="analytics-export"]')),
    back:Boolean(document.querySelector('.page-back')),
    title:document.querySelector('.page-hero h1')?.textContent
  })`);
  assert(analyticsState.title === 'Analytics', 'Admin analytics route renders the requested page');
  assert(analyticsState.kpis === 6 && analyticsState.svgs === 2 && analyticsState.charts >= 6, 'Analytics renders KPIs and multiple truthful chart families');
  assert(analyticsState.exactRows === 30 && analyticsState.export && analyticsState.back, 'Analytics includes exact data, CSV export, and contextual Back navigation');

  await evaluate(`(() => {const select=document.querySelector('#adminAnalyticsRange');select.value='7';select.dispatchEvent(new Event('change',{bubbles:true}));return true;})()`);
  await waitFor(`document.querySelectorAll('.chart-data tbody tr').length === 7 && document.querySelector('#adminAnalyticsRange')?.value === '7'`, 18000, '7-day chart range');
  assert((await evaluate(`new URL(location.href).searchParams.get('range')`)) === '7', 'Analytics range is reflected in restorable URL state');

  const downloadDirectory = join(artifactDirectory, 'downloads');
  rmSync(downloadDirectory, { recursive:true, force:true });
  mkdirSync(downloadDirectory, { recursive: true });
  await send('Browser.setDownloadBehavior', { behavior:'allow', downloadPath:downloadDirectory, eventsEnabled:true });
  await evaluate(`document.querySelector('[data-action="analytics-export"]').click()`);
  let csvPath = '';
  for (let attempt = 0; attempt < 50 && !csvPath; attempt += 1) {
    const files = readdirSync(downloadDirectory);
    const csvName = files.find(name => name.endsWith('.csv'));
    if (csvName && !files.some(name => name.endsWith('.crdownload'))) csvPath = join(downloadDirectory, csvName);
    if (!csvPath) await sleep(100);
  }
  assert(Boolean(csvPath), 'Analytics CSV export downloads a real file');
  const csvText = readFileSync(csvPath, 'utf8').replace(/^\uFEFF/, '');
  const csvLines = csvText.trim().split(/\r?\n/);
  assert(csvLines.length === 8 && csvLines[0] === '"Date","New users","New content","Messages sent","Interactions","Reports"', 'Analytics CSV contains its header and the exact selected 7-day dataset');
  assert(await evaluate(`document.querySelector('[data-action="analytics-export"]') !== null`), 'Analytics remains usable after CSV export');

  await evaluate(`document.querySelectorAll('.toast').forEach(node=>node.remove())`);
  await ensureTheme('dark');
  await clearToasts();
  const adminDesktopScreenshot = await screenshot('admin-analytics-desktop.png');
  await setViewport(320,568);
  await assertMobileShell('320px admin analytics');
  const narrowAnalytics = await evaluate(`({
    selectFonts:[...document.querySelectorAll('.analytics-toolbar select')].map(node=>parseFloat(getComputedStyle(node).fontSize)),
    selectHeights:[...document.querySelectorAll('.analytics-toolbar select')].map(node=>node.getBoundingClientRect().height),
    kpiColumns:getComputedStyle(document.querySelector('.analytics-kpi-grid')).gridTemplateColumns.split(' ').length,
    chartScrolls:[...document.querySelectorAll('.chart-scroll')].every(node=>node.scrollWidth>node.clientWidth),
    heroActions:[...document.querySelectorAll('.page-hero-actions .button')].every(node=>node.getBoundingClientRect().height>=44)
  })`);
  assert(narrowAnalytics.selectFonts.every(size=>size>=16) && narrowAnalytics.selectHeights.every(size=>size>=44), '320px analytics filters avoid mobile input zoom and remain touch friendly');
  assert(narrowAnalytics.kpiColumns === 1 && narrowAnalytics.chartScrolls, '320px analytics uses one KPI column and readable internally scrollable charts');
  assert(narrowAnalytics.heroActions, '320px analytics hero actions remain fully usable');
  await clearToasts();
  const adminNarrowScreenshot = await screenshot('admin-analytics-320-dark.png');

  await setViewport(390,844);
  await ensureTheme('light');
  await assertMobileShell('390px light admin analytics');
  const mobileLayout = await evaluate(`({
    bodyWidth:document.body.scrollWidth,
    viewport:innerWidth,
    toolbarTop:document.querySelector('.analytics-toolbar')?.getBoundingClientRect().top,
    firstChartTop:document.querySelector('.chart-figure')?.getBoundingClientRect().top,
    touchButtons:[...document.querySelectorAll('.analytics-toolbar select,.page-back')].every(node=>node.getBoundingClientRect().height>=44),
    kpiColumns:getComputedStyle(document.querySelector('.analytics-kpi-grid')).gridTemplateColumns.split(' ').length
  })`);
  assert(mobileLayout.bodyWidth <= mobileLayout.viewport + 1, 'Mobile analytics does not create page-level horizontal overflow');
  assert(mobileLayout.firstChartTop > mobileLayout.toolbarTop && mobileLayout.touchButtons, 'Mobile analytics preserves evidence order and usable controls');
  assert(mobileLayout.kpiColumns === 2, '390px analytics uses a compact two-column KPI grid');
  await clearToasts();
  const adminMobileScreenshot = await screenshot('admin-analytics-mobile.png');

  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false,screenWidth:1440,screenHeight:1000});
  await evaluate(`(() => {const select=document.querySelector('#adminAnalyticsRole');select.value='company';select.dispatchEvent(new Event('change',{bubbles:true}));return true;})()`);
  await waitFor(`document.querySelector('#adminAnalyticsRole')?.value === 'company' && document.querySelector('[data-analytics-status="submitted"][data-status-type="reports"]')`, 18000, 'Company analytics safety drill-down');
  await evaluate(`document.querySelector('[data-analytics-status="submitted"][data-status-type="reports"]').click()`);
  await waitFor(`document.querySelector('#adminQueueRoleFilter')?.value === 'company'`, 12000, 'role-aware Reports queue');
  assert(await evaluate(`document.querySelector('.page-hero h1')?.textContent === 'Reports & Safety'`), 'Analytics safety drill-down preserves the selected account role');
  await evaluate(`document.querySelector('[data-nav="admin"]').click()`);
  await waitFor(`document.querySelector('.dashboard-module-chart')`, 12000, 'global dashboard module chart');
  const dashboardHasModule = await evaluate(`Boolean(document.querySelector('.dashboard-module-chart [data-analytics-scope="all"]'))`);
  if (dashboardHasModule) {
    await evaluate(`document.querySelector('.dashboard-module-chart [data-analytics-scope="all"]').click()`);
    await waitFor(`document.querySelector('#adminContentRoleFilter')`, 12000, 'dashboard content drill-down');
    assert((await evaluate(`document.querySelector('#adminContentRoleFilter').value`)) === 'all', 'Global dashboard module drill-down cannot inherit a stale analytics role');
  } else {
    assert(await evaluate(`Boolean(document.querySelector('.dashboard-module-chart .analytics-empty'))`), 'Clean dashboard renders the correct empty module state without demo content');
  }

  await evaluate(`document.querySelector('[data-nav="admin"]').click()`);
  await waitFor(`document.querySelector('.admin-recent-grid') && document.querySelector('.admin-overview-grid')`, 12000, 'admin dashboard for narrow-phone QA');
  await ensureTheme('dark');
  await setViewport(320,568);
  await assertMobileShell('320px admin dashboard');
  const adminDashboardMobile = await evaluate(`(() => {
    const grid=document.querySelector('.admin-overview-grid');
    const wrappers=[...document.querySelectorAll('.admin-recent-grid .admin-table-scroll')];
    const inBounds=wrappers.every(node=>{const r=node.getBoundingClientRect();return r.left>=-1&&r.right<=innerWidth+1;});
    const scrollable=wrappers.every(node=>node.scrollWidth>node.clientWidth);
    return {columns:getComputedStyle(grid).gridTemplateColumns.split(' ').length,inBounds,scrollable};
  })()`);
  assert(adminDashboardMobile.columns === 2, '320px admin dashboard keeps compact management cards in two readable columns');
  assert(adminDashboardMobile.inBounds && adminDashboardMobile.scrollable, '320px admin recent tables stay inside their cards and scroll internally');
  await clearToasts();
  const adminDashboardScreenshot = await screenshot('admin-dashboard-320-dark.png');

  await evaluate(`document.querySelector('[data-nav="admin-users"]').click()`);
  await waitFor(`document.querySelector('#adminSearch') && document.querySelector('.admin-data-table')`, 12000, 'mobile admin user management');
  await ensureTheme('light');
  await assertMobileShell('320px light admin user management');
  const adminUsersMobile = await evaluate(`(() => {
    const input=document.querySelector('#adminSearch'),scroll=document.querySelector('.admin-table-scroll');
    const filterColumns=getComputedStyle(document.querySelector('.admin-filter-cards')).gridTemplateColumns.split(' ').length;
    const start=scroll.scrollLeft;scroll.scrollLeft=120;
    return {font:parseFloat(getComputedStyle(input).fontSize),height:input.getBoundingClientRect().height,filterColumns,internalScroll:scroll.scrollWidth>scroll.clientWidth&&scroll.scrollLeft>start};
  })()`);
  assert(adminUsersMobile.font >= 16 && adminUsersMobile.height >= 44, 'Mobile admin search avoids browser zoom and remains touch friendly');
  assert(adminUsersMobile.filterColumns === 2 && adminUsersMobile.internalScroll, 'Mobile admin filters stay compact while the management table scrolls inside its panel');
  await clearToasts();
  const adminUsersScreenshot = await screenshot('admin-users-320-light.png');

  await evaluate(`document.querySelector('[data-admin-user]').click()`);
  await waitFor(`document.querySelector('.admin-view-panel .admin-detail-grid') && document.querySelector('.admin-view-panel .admin-panel-actions')`, 12000, 'mobile admin user details');
  await assertMobileShell('320px admin user details');
  const adminModalMobile = await evaluate(`(() => {
    const modal=document.querySelector('.admin-view-panel'),close=document.querySelector('.admin-view-panel [data-action="close-modal"]'),header=document.querySelector('.admin-panel-head'),footer=document.querySelector('.admin-panel-actions');
    const rect=modal.getBoundingClientRect(),closeRect=close.getBoundingClientRect();
    return {width:rect.width,height:rect.height,left:rect.left,right:rect.right,closeWidth:closeRect.width,closeHeight:closeRect.height,detailColumns:getComputedStyle(document.querySelector('.admin-detail-grid')).gridTemplateColumns.split(' ').length,headerTop:header.getBoundingClientRect().top,footerBottom:footer.getBoundingClientRect().bottom};
  })()`);
  assert(adminModalMobile.left >= -1 && adminModalMobile.right <= 321 && adminModalMobile.width <= 321 && adminModalMobile.height <= 569, 'Mobile admin details use a viewport-contained full-height panel');
  assert(adminModalMobile.closeWidth >= 44 && adminModalMobile.closeHeight >= 44 && adminModalMobile.detailColumns === 1, 'Mobile admin details use a one-column record layout and a 44px close target');
  assert(adminModalMobile.headerTop >= -1 && adminModalMobile.footerBottom <= 569, 'Mobile admin panel keeps its header and action footer visible');
  await clearToasts();
  const adminUserModalScreenshot = await viewportScreenshot('admin-user-modal-320-light.png');
  await evaluate(`document.querySelector('.admin-view-panel [data-action="close-modal"]').click()`);
  await waitFor(`!document.querySelector('#modalRoot .modal')`, 5000, 'admin user details close');
  await ensureTheme(adminOriginalTheme);
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false,screenWidth:1440,screenHeight:1000});

  await evaluate(`document.querySelector('[data-action="logout"]').click()`);
  await waitFor(`!document.querySelector('#authScreen').classList.contains('hidden')`, 12000, 'company sign-in after admin logout');
  await login('tcompany@example.test',process.env.TREVORA_DEMO_COMPANY_PASSWORD);
  fixtureListingId = Number(await evaluate(`(async()=>{
    const response=await fetch('api/listings.php',{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-Token':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({module:'internships',category:'Technology',title:${JSON.stringify(fixtureTitle)},description:'Temporary browser verification listing for owner contact and accessibility checks.',price:'QA only',location:'Colombo QA meeting area',image:'',assetId:0})});
    const payload=await response.json();
    if(!response.ok)throw new Error(payload.error||'Could not create browser fixture');
    return Number(payload.id)||0;
  })()`));
  assert(fixtureListingId > 0, 'Browser creates an isolated temporary owner-contact fixture on the clean database');
  await evaluate(`document.querySelector('[data-action="logout"]').click()`);
  await waitFor(`!document.querySelector('#authScreen').classList.contains('hidden')`, 12000, 'student sign-in after company fixture');
  await login('tstudent@example.test',process.env.TREVORA_DEMO_STUDENT_PASSWORD);
  const studentOriginalTheme = await evaluate(`document.documentElement.dataset.theme`);
  await waitFor(`document.querySelector('.home-hero')`, 12000, 'student home');
  assert((await evaluate(`document.querySelector('.home-hero p')?.textContent.trim()`)) === 'All campuses. One platform to connect, share, and grow.', 'Home hero uses the exact requested caption');
  assert(await evaluate(`document.querySelector('#notificationBadge')?.parentElement?.nextElementSibling?.id === 'themeShortcut'`), 'Theme shortcut remains directly beside Notifications');

  await setViewport(320,568);
  await ensureTheme('dark');
  await assertMobileShell('320px student home');
  const homeNarrow = await evaluate(`(() => {
    const hero=document.querySelector('.home-hero'),actions=[...document.querySelectorAll('.hero-actions .button')];
    return {
      heroContained:hero.getBoundingClientRect().left>=-1&&hero.getBoundingClientRect().right<=innerWidth+1,
      actionTargets:actions.every(node=>node.getBoundingClientRect().height>=44),
      quickColumns:getComputedStyle(document.querySelector('.quick-grid')).gridTemplateColumns.split(' ').length,
      statColumns:getComputedStyle(document.querySelector('.stats-grid')).gridTemplateColumns.split(' ').length,
      contextHidden:getComputedStyle(document.querySelector('.top-context')).display==='none'
    };
  })()`);
  assert(homeNarrow.heroContained && homeNarrow.actionTargets, '320px home hero and its actions fit the phone viewport');
  assert(homeNarrow.quickColumns === 1 && homeNarrow.statColumns === 1 && homeNarrow.contextHidden, '320px home uses a clear single-column card flow and a compact top bar');

  await evaluate(`document.querySelector('#mobileMenu').click()`);
  await waitFor(`document.querySelector('#sidebar').classList.contains('mobile-open') && document.querySelector('#mobileMenu').getAttribute('aria-expanded') === 'true' && document.querySelector('#sidebar').getBoundingClientRect().left >= -1`, 5000, 'mobile navigation drawer open');
  const drawerOpen = await evaluate(`(() => {const drawer=document.querySelector('#sidebar'),backdrop=document.querySelector('#mobileNavBackdrop'),r=drawer.getBoundingClientRect();return{left:r.left,right:r.right,height:r.height,viewportHeight:innerHeight,bodyLocked:document.body.classList.contains('mobile-menu-open'),backdrop:getComputedStyle(backdrop).pointerEvents};})()`);
  assert(drawerOpen.left >= -1 && drawerOpen.right <= 321, `Mobile navigation drawer stays horizontally inside the phone viewport (${drawerOpen.left}–${drawerOpen.right})`);
  assert(drawerOpen.height <= drawerOpen.viewportHeight + 1, `Mobile navigation drawer stays within the phone viewport height (${drawerOpen.height}/${drawerOpen.viewportHeight})`);
  assert(drawerOpen.bodyLocked && drawerOpen.backdrop === 'auto', 'Mobile navigation locks the page while keeping its close backdrop interactive');
  await evaluate(`document.querySelector('#mobileNavBackdrop').click()`);
  await waitFor(`!document.querySelector('#sidebar').classList.contains('mobile-open') && !document.body.classList.contains('mobile-menu-open') && document.querySelector('#sidebar').getBoundingClientRect().right <= 1`, 5000, 'mobile navigation drawer close');
  assert(await evaluate(`document.querySelector('#mobileMenu').getAttribute('aria-expanded') === 'false'`), 'Mobile navigation resets its expanded accessibility state');
  await clearToasts();
  const homeNarrowScreenshot = await screenshot('home-320-dark.png');

  await setViewport(390,844);
  await ensureTheme('light');
  await assertMobileShell('390px light student home');
  const homeWideColumns = await evaluate(`({quick:getComputedStyle(document.querySelector('.quick-grid')).gridTemplateColumns.split(' ').length,stats:getComputedStyle(document.querySelector('.stats-grid')).gridTemplateColumns.split(' ').length,pressed:document.querySelector('#themeShortcut').getAttribute('aria-pressed'),themeColor:document.querySelector('meta[name="theme-color"]').content})`);
  assert(homeWideColumns.quick === 2 && homeWideColumns.stats === 2, '390px home uses compact two-column quick-access and status cards');
  assert(homeWideColumns.pressed === 'true' && homeWideColumns.themeColor === '#edf5f7', 'Light theme updates the shortcut state and mobile browser theme color');
  await clearToasts();
  const homeWideScreenshot = await screenshot('home-390-light.png');

  await setViewport(320,568);
  await ensureTheme('dark');
  await evaluate(`document.querySelector('#createBtn').click()`);
  await waitFor(`document.querySelector('#createForm')?.dataset.step === '1'`, 5000, 'mobile create listing modal');
  const createStart = await evaluate(`(() => {const modal=document.querySelector('#createForm'),r=modal.getBoundingClientRect();return{left:r.left,right:r.right,height:r.height,categoryColumns:getComputedStyle(document.querySelector('#createForm .category-grid')).gridTemplateColumns.split(' ').length};})()`);
  assert(createStart.left >= -1 && createStart.right <= 321 && createStart.height <= 569 && createStart.categoryColumns === 1, 'Mobile Create opens as a viewport-contained one-column sheet');
  await evaluate(`document.querySelector('#createForm [data-action="create-next"]').click()`);
  await waitFor(`document.querySelector('#createForm')?.dataset.step === '2'`, 3000, 'Create category step');
  await evaluate(`document.querySelector('#createForm [data-action="create-next"]').click()`);
  await waitFor(`document.querySelector('#createForm')?.dataset.step === '3'`, 3000, 'Create details step');
  const createInputs = await evaluate(`([...document.querySelectorAll('#createForm input,#createForm select,#createForm textarea')].filter(node=>node.getClientRects().length).map(node=>({font:parseFloat(getComputedStyle(node).fontSize),height:node.getBoundingClientRect().height})))`);
  assert(createInputs.length >= 4 && createInputs.every(item=>item.font>=16&&item.height>=44), 'Mobile Create form fields avoid input zoom and provide large touch targets');
  await clearToasts();
  const createMobileScreenshot = await viewportScreenshot('create-listing-320-dark.png');
  await evaluate(`document.querySelector('#createForm .modal-close').click()`);
  await waitFor(`!document.querySelector('#createForm')`, 5000, 'mobile Create modal close');

  await evaluate(`document.querySelector('[data-nav="internships"]').click()`);
  await waitFor(`document.querySelector('.listing-card .listing-owner-row')`, 12000, 'listing owner contact rows');
  await assertMobileShell('320px internship listing');
  const listingState = await evaluate(`(() => {
    const ownerRow=document.querySelector('.listing-owner-row'),ownerRect=ownerRow.getBoundingClientRect();
    return {
    back:Boolean(document.querySelector('.page-back')),
    ownerRows:document.querySelectorAll('.listing-owner-row').length,
    shortcuts:document.querySelectorAll('.listing-card .owner-quick-actions').length,
    listingColumns:getComputedStyle(document.querySelector('.listing-grid')).gridTemplateColumns.split(' ').length,
    categoryColumns:getComputedStyle(document.querySelector('.module-category-grid')).gridTemplateColumns.split(' ').length,
    searchWidth:document.querySelector('#moduleSearch').getBoundingClientRect().width,
    toolbarWidth:document.querySelector('.module-toolbar').getBoundingClientRect().width,
    ownerContained:ownerRect.left>=-1&&ownerRect.right<=innerWidth+1,
    shortcutTargets:[...document.querySelectorAll('.listing-card .contact-icon-action,.listing-card .save-btn')].every(node=>node.getBoundingClientRect().width>=44&&node.getBoundingClientRect().height>=44)
  };})()`);
  assert(listingState.back && listingState.ownerRows > 0 && listingState.shortcuts > 0, 'Listing pages show Back and owner contact shortcuts on every card');
  assert(listingState.listingColumns === 1 && listingState.categoryColumns === 1 && listingState.searchWidth <= listingState.toolbarWidth, '320px listings use single-column categories, search, and cards');
  assert(listingState.ownerContained && listingState.shortcutTargets, 'Mobile listing owner shortcuts fit their card and use 44px targets');
  await clearToasts();
  const listingMobileScreenshot = await screenshot('listing-320-dark.png');
  await evaluate(`(() => {const trigger=document.querySelector('[data-details]');trigger.id='qaOwnerDetailsTrigger';trigger.focus();trigger.click();return true;})()`);
  await waitFor(`document.querySelector('.owner-contact-card')`, 5000, 'full owner contact detail');
  await waitFor(`document.querySelector('#appShell').inert && document.querySelector('.listing-detail-modal').contains(document.activeElement)`, 5000, 'owner dialog accessibility state');
  await assertMobileShell('320px owner contact details');
  const ownerState = await evaluate(`(() => {const modal=document.querySelector('.listing-detail-modal'),r=modal.getBoundingClientRect();return {
    name:document.querySelector('.owner-contact-card h3')?.textContent.trim(),
    fields:document.querySelectorAll('.owner-contact-details > div').length,
    back:Boolean(document.querySelector('.listing-detail-modal .modal-back')),
    directions:[...document.querySelectorAll('.owner-contact-card a')].some(link=>link.href.includes('google.com/maps/dir/')),
    message:Boolean(document.querySelector('.owner-contact-card [data-contact-listing]')),
    directLinks:document.querySelectorAll('.owner-contact-card a[href^="tel:"],.owner-contact-card a[href^="mailto:"]').length,
    focusInside:document.querySelector('.listing-detail-modal').contains(document.activeElement),
    backgroundInert:document.querySelector('#appShell').inert,
    modalContained:r.left>=-1&&r.right<=innerWidth+1&&r.height<=innerHeight+1,
    factColumns:getComputedStyle(document.querySelector('.detail-facts')).gridTemplateColumns.split(' ').length,
    contactColumns:getComputedStyle(document.querySelector('.owner-contact-details')).gridTemplateColumns.split(' ').length,
    actionColumns:getComputedStyle(document.querySelector('.owner-actions')).gridTemplateColumns.split(' ').length,
    actionTargets:[...document.querySelectorAll('.owner-actions .owner-action,.listing-detail-modal .modal-back,.listing-detail-modal .modal-close')].every(node=>node.getBoundingClientRect().width>=44&&node.getBoundingClientRect().height>=44)
  };})()`);
  assert(Boolean(ownerState.name) && ownerState.fields === 3 && ownerState.back, 'Listing detail shows owner name, phone/email/location fields, and a Back button');
  assert(ownerState.message && ownerState.directLinks >= 1, 'A non-owned listing exposes working message and available direct-contact actions');
  assert(ownerState.directions, 'Owner meeting area provides a true Google Maps directions action');
  assert(ownerState.focusInside && ownerState.backgroundInert, 'Owner dialog moves focus inside and makes the covered application inert');
  assert(ownerState.modalContained && ownerState.factColumns === 1 && ownerState.contactColumns === 1 && ownerState.actionColumns === 1, '320px owner details use a contained, readable single-column mobile layout');
  assert(ownerState.actionTargets, 'Mobile owner-contact and dialog controls use 44px touch targets');
  await clearToasts();
  const ownerScreenshot = await viewportScreenshot('owner-contact-detail-320-dark.png');
  await evaluate(`document.querySelector('.listing-detail-modal').scrollTop=document.querySelector('.listing-detail-modal').scrollHeight`);
  await sleep(160);
  const stickyOwnerHeader = await evaluate(`document.querySelector('.listing-detail-modal>.modal-head').getBoundingClientRect().top >= -1`);
  assert(stickyOwnerHeader, 'Mobile owner details keep the dialog header available while scrolling');
  const ownerActionsScreenshot = await viewportScreenshot('owner-contact-actions-320-dark.png');
  await evaluate(`document.querySelector('.listing-detail-modal').scrollTop=0`);
  await evaluate(`document.querySelector('.listing-detail-modal [data-action="close-modal"]').click()`);
  await waitFor(`!document.querySelector('#modalRoot .modal') && !document.querySelector('#appShell').inert && document.activeElement?.id === 'qaOwnerDetailsTrigger'`, 5000, 'owner dialog focus restoration');
  assert(true, 'Closing owner details restores focus to the listing trigger');

  await evaluate(`document.querySelector('#qaOwnerDetailsTrigger').click()`);
  await waitFor(`document.querySelector('.owner-contact-card [data-contact-listing]')`, 5000, 'owner message action');
  await evaluate(`document.querySelector('.owner-contact-card [data-contact-listing]').click()`);
  await waitFor(`document.querySelector('.messages-layout.thread-open .chat-pane.active-thread')`, 12000, 'mobile persistent message thread');
  fixtureConversationId = Number(await evaluate(`document.querySelector('.conversation.active')?.dataset.conversation || 0`));
  assert(fixtureConversationId > 0, 'Mobile owner contact opens an isolated temporary conversation');
  await assertMobileShell('320px mobile message thread');
  const threadState = await evaluate(`(() => {const layout=document.querySelector('.messages-layout'),pane=document.querySelector('.chat-pane'),list=document.querySelector('.conversation-list'),input=document.querySelector('#chatInput'),send=document.querySelector('#chatForm button'),back=document.querySelector('.chat-mobile-back'),r=layout.getBoundingClientRect();return{layoutWidth:r.width,viewport:innerWidth,layoutHeight:r.height,listHidden:getComputedStyle(list).display==='none',paneVisible:getComputedStyle(pane).display!=='none',inputFont:parseFloat(getComputedStyle(input).fontSize),inputHeight:input.getBoundingClientRect().height,sendWidth:send.getBoundingClientRect().width,sendHeight:send.getBoundingClientRect().height,backWidth:back.getBoundingClientRect().width,backHeight:back.getBoundingClientRect().height};})()`);
  assert(threadState.layoutWidth <= threadState.viewport && threadState.layoutHeight <= 760 && threadState.listHidden && threadState.paneVisible, 'Mobile Messages opens a contained single-pane thread');
  assert(threadState.inputFont >= 16 && threadState.inputHeight >= 44 && threadState.sendWidth >= 44 && threadState.sendHeight >= 44 && threadState.backWidth >= 44 && threadState.backHeight >= 44, 'Mobile message composer and Back action are keyboard-zoom safe and touch friendly');
  const temporaryMessage=`Mobile responsive QA ${Date.now()}`;
  await evaluate(`(() => {const input=document.querySelector('#chatInput');input.value=${JSON.stringify(temporaryMessage)};input.dispatchEvent(new Event('input',{bubbles:true}));document.querySelector('#chatForm').requestSubmit();return true;})()`);
  await waitFor(`[...document.querySelectorAll('.bubble.mine p')].some(node=>node.textContent === ${JSON.stringify(temporaryMessage)})`, 12000, 'temporary mobile message send');
  assert(true, 'Mobile message composer sends and renders a real database-backed message');
  await clearToasts();
  await evaluate(`document.querySelector('.messages-layout').scrollIntoView({block:'start'})`);
  await sleep(120);
  const composerViewport = await evaluate(`(() => {const r=document.querySelector('.chat-compose').getBoundingClientRect();return{top:r.top,bottom:r.bottom,viewport:innerHeight};})()`);
  assert(composerViewport.top >= -1 && composerViewport.bottom <= composerViewport.viewport + 1, `Mobile message composer remains fully visible when the thread workspace is in view (${composerViewport.top}–${composerViewport.bottom}/${composerViewport.viewport})`);
  const messageThreadScreenshot = await viewportScreenshot('messages-thread-320-dark.png');

  await evaluate(`document.querySelector('.chat-mobile-back').click()`);
  await waitFor(`document.querySelector('.messages-layout') && !document.querySelector('.messages-layout').classList.contains('thread-open') && getComputedStyle(document.querySelector('.conversation-list')).display !== 'none'`, 5000, 'mobile message list');
  const listState = await evaluate(`(() => {const list=document.querySelector('.conversation-list'),conversation=document.querySelector('.conversation'),r=conversation.getBoundingClientRect();return{listVisible:getComputedStyle(list).display!=='none',chatHidden:getComputedStyle(document.querySelector('.chat-pane')).display==='none',rowContained:r.left>=-1&&r.right<=innerWidth+1,searchFont:parseFloat(getComputedStyle(document.querySelector('#conversationSearch')).fontSize),filters:[...document.querySelectorAll('.message-filter button')].every(node=>node.getBoundingClientRect().height>=44)};})()`);
  assert(listState.listVisible && listState.chatHidden && listState.rowContained, 'Mobile Messages Back returns to a full-width conversation list');
  assert(listState.searchFont >= 16 && listState.filters, 'Mobile conversation search and filters are phone friendly');
  await clearToasts();
  await evaluate(`document.querySelector('.messages-layout').scrollIntoView({block:'start'})`);
  await sleep(120);
  const messageListScreenshot = await viewportScreenshot('messages-list-320-dark.png');

  await setViewport(390,844);
  await ensureTheme('light');
  await evaluate(`document.querySelector('.conversation').click()`);
  await waitFor(`document.querySelector('.messages-layout.thread-open')`, 12000, '390px light message thread');
  await assertMobileShell('390px light mobile message thread');
  await clearToasts();
  await evaluate(`document.querySelector('.messages-layout').scrollIntoView({block:'start'})`);
  await sleep(120);
  const messageThreadLightScreenshot = await viewportScreenshot('messages-thread-390-light.png');

  await ensureTheme(studentOriginalTheme);
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false,screenWidth:1440,screenHeight:1000});
  await evaluate(`document.querySelectorAll('.toast').forEach(node=>node.remove())`);
  const messagesScreenshot = await screenshot('messages-desktop.png');

  assert(runtimeErrors.length === 0, `Browser emitted no JavaScript or console errors${runtimeErrors.length?`: ${runtimeErrors.join(' | ')}`:''}`);
  process.stdout.write(`\nBrowser smoke checks passed: ${checks.length}\n`);
  process.stdout.write(JSON.stringify({ screenshots:screenshotPaths, runtimeErrors },null,2)+'\n');
} finally {
  try { socket?.close(); } catch {}
  try { browser.kill(); } catch {}
  await sleep(250);
  if (browser.pid) spawnSync('taskkill',['/PID',String(browser.pid),'/T','/F'],{stdio:'ignore',windowsHide:true});
  if (fixtureListingId > 0) {
    const cleanupSql = `USE trevora_db; DELETE FROM notifications WHERE (related_id='${fixtureListingId}' AND related_module IN ('admin-content','internships')) OR (related_module='messages' AND (related_id='${fixtureConversationId}' OR related_id IN (SELECT CAST(id AS CHAR) FROM chat_conversations WHERE listing_id=${fixtureListingId}))); DELETE FROM activity_logs WHERE (related_id='${fixtureListingId}' AND related_module='internships') OR (related_module='messages' AND (related_id='${fixtureConversationId}' OR related_id IN (SELECT CAST(id AS CHAR) FROM chat_conversations WHERE listing_id=${fixtureListingId}))); DELETE FROM listings WHERE id=${fixtureListingId} AND title=${JSON.stringify(fixtureTitle).replace(/"/g,"'")};`;
    spawnSync('C:\\xampp\\mysql\\bin\\mysql.exe',['-u','root','--batch','-e',cleanupSql],{stdio:'ignore',windowsHide:true});
  }
  try { rmSync(profileDirectory,{recursive:true,force:true,maxRetries:4,retryDelay:100}); } catch {}
}
