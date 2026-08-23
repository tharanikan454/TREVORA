(() => {
  'use strict';

  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  let csrf = $('meta[name="csrf-token"]')?.content || '';
  const endpoints = { auth: 'api/auth.php', notices: 'api/notices.php', state: 'api/state.php', listings: 'api/listings.php', upload: 'api/upload.php', support: 'api/support.php', profile: 'api/profile.php', notifications: 'api/notifications.php', admin: 'api/admin.php' };
  const safe = value => String(value ?? '').replace(/[&<>'"]/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[char]));
  const titleCase = value => String(value).replace(/[-_]/g, ' ').replace(/\b\w/g, letter => letter.toUpperCase());
  const relativeTime = date => {
    const seconds = Math.max(1, Math.floor((Date.now() - new Date(date || Date.now()).getTime()) / 1000));
    if (seconds < 60) return 'Just now';
    if (seconds < 3600) return `${Math.floor(seconds / 60)}m ago`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)}h ago`;
    return `${Math.floor(seconds / 86400)}d ago`;
  };

  const iconPaths = {
    home:'<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M9 20v-6h6v6"/>',
    'shopping-bag':'<path d="M6 8h12l1 12H5L6 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/>',
    handshake:'<path d="m11 17 2 2a2 2 0 0 0 3-3"/><path d="m14 14 3 3a2 2 0 0 0 3-3l-5-5-2 2a2 2 0 0 1-3-3l3-3a4 4 0 0 1 5 0l3 3"/><path d="m5 11-2 2 5 5a2 2 0 0 0 3-3"/><path d="m8 14 3 3"/><path d="M2 7l4-4 3 3-4 4z"/>',
    briefcase:'<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12h18M10 12v2h4v-2"/>',
    building:'<path d="M3 21h18M6 21V4h12v17M9 8h2M13 8h2M9 12h2M13 12h2M9 16h2M13 16h2"/>',
    car:'<path d="m5 17-2-2v-5l2-5h14l2 5v5l-2 2"/><path d="M5 10h14M7 17v2M17 17v2"/><circle cx="7.5" cy="14" r="1"/><circle cx="16.5" cy="14" r="1"/>',
    gamepad:'<path d="M6 8h12a4 4 0 0 1 4 4v4a3 3 0 0 1-5 2l-2-2H9l-2 2a3 3 0 0 1-5-2v-4a4 4 0 0 1 4-4Z"/><path d="M8 12v4M6 14h4M16 13h.01M19 15h.01"/>',
    calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>',
    megaphone:'<path d="m3 11 15-5v12L3 13v-2Z"/><path d="M11.6 15.9 13 21H7l-1.8-7"/><path d="M21 10v4"/>',
    'message-circle':'<path d="M21 15a4 4 0 0 1-4 4H8l-5 3 1.7-5A8 8 0 1 1 21 15Z"/>',
    bell:'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
    bookmark:'<path d="M6 3h12v18l-6-4-6 4V3Z"/>',
    info:'<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>',
    phone:'<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.4 19.4 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.8a2 2 0 0 1-.4 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"/>',
    user:'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    settings:'<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-2.8 2.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-4V21a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 3 14H2.8v-4H3a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.2 7 7 4.2l.1.1A1.7 1.7 0 0 0 9 4.6 1.7 1.7 0 0 0 10 3V2.8h4V3a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1L19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v4H21a1.7 1.7 0 0 0-1.6 1Z"/>',
    'circle-plus':'<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
    logout:'<path d="M10 17l5-5-5-5M15 12H3"/><path d="M14 3h5a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-5"/>',
    search:'<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
    x:'<path d="m6 6 12 12M18 6 6 18"/>',
    pin:'<path d="m12 17-5 5M5 9l4-4 7 7-4 4-7-7ZM14 3l7 7"/>',
    menu:'<path d="M4 6h16M4 12h16M4 18h16"/>',
    'chevron-down':'<path d="m6 9 6 6 6-6"/>',
    'arrow-right':'<path d="M5 12h14M13 6l6 6-6 6"/>',
    eye:'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    pencil:'<path d="m4 20 4-1 11-11-3-3L5 16l-1 4ZM14 6l3 3"/>',
    trash:'<path d="M4 7h16M9 7V4h6v3M7 7l1 14h8l1-14M10 11v6M14 11v6"/>',
    check:'<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
    star:'<path d="m12 2 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1 3-6Z"/>',
    flag:'<path d="M5 22V4M5 4h11l-1 4 1 4H5"/>',
    graduation:'<path d="m2 10 10-5 10 5-10 5-10-5Z"/><path d="M6 12v5c3 2 9 2 12 0v-5M22 10v6"/>',
    'graduation-cap':'<path d="m2 10 10-5 10 5-10 5-10-5Z"/><path d="M6 12v5c3 2 9 2 12 0v-5"/>',
    globe:'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    users:'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
    dashboard:'<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    layers:'<path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/>',
    'bell-ring':'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4M2 8l2-2M22 8l-2-2"/>',
    lifebuoy:'<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/><path d="m5.6 5.6 4.3 4.3M14.1 14.1l4.3 4.3M18.4 5.6l-4.3 4.3M9.9 14.1l-4.3 4.3"/>',
    chart:'<path d="M3 3v18h18"/><path d="m7 16 4-5 3 3 5-7"/>',
    scroll:'<path d="M6 3h12v14a4 4 0 0 1-4 4H6a4 4 0 0 0 4-4V5a2 2 0 0 0-4 0v12H3"/><path d="M10 7h5M10 11h5"/>',
    shield:'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
    'book-open':'<path d="M2 4h6a4 4 0 0 1 4 4v13a4 4 0 0 0-4-4H2V4ZM22 4h-6a4 4 0 0 0-4 4v13a4 4 0 0 1 4-4h6V4Z"/>',
    monitor:'<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
    armchair:'<path d="M5 11V6a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v5"/><path d="M5 10a3 3 0 0 0-3 3v4h20v-4a3 3 0 0 0-3-3M5 17v4M19 17v4"/>',
    grid:'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    code:'<path d="m8 9-4 3 4 3M16 9l4 3-4 3M14 5l-4 14"/>',
    camera:'<path d="M14.5 4 16 7h4a2 2 0 0 1 2 2v10H2V9a2 2 0 0 1 2-2h4l1.5-3h5Z"/><circle cx="12" cy="13" r="4"/>',
    printer:'<path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5h20v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/>',
    trophy:'<path d="M8 4h8v5a4 4 0 0 1-8 0V4ZM12 13v5M8 22h8M9 18h6M8 6H4v2a4 4 0 0 0 4 4M16 6h4v2a4 4 0 0 1-4 4"/>'
  };
  const icon = name => `<svg class="lucide-icon" viewBox="0 0 24 24" aria-hidden="true">${iconPaths[name] || iconPaths.info}</svg>`;
  const hydrateIcons = (root=document) => $$('[data-icon]',root).forEach(node => { node.innerHTML=icon(node.dataset.icon); });

  const modules = {
    marketplace: { title: 'Marketplace', icon: 'shopping-bag', subtitle: 'Buy and sell within your trusted university community.', image: 'assets/images/marketplace.jpg', categories: ['All','Books','Electronics','Furniture','Fashion','Sports','Other'] },
    services: { title: 'Student Services', icon: 'handshake', subtitle: 'Skilled students helping students get more done.', image: 'assets/images/electronics.jpg', categories: ['All','Tutoring','Programming','Graphic Design','Photography','Printing','Video Editing'] },
    internships: { title: 'Internships', icon: 'briefcase', subtitle: 'Launch your career through verified student opportunities.', image: 'assets/images/internship.jpg', categories: ['All','Technology','Business','Engineering','Design','Marketing','Finance'] },
    accommodation: { title: 'Accommodation', icon: 'building', subtitle: 'Find a comfortable student-friendly place to call home.', image: 'assets/images/accommodation.jpg', categories: ['All','Room','Apartment','House','Boarding'] },
    roommates: { title: 'Roommates', icon: 'users', subtitle: 'Find compatible people to share your next home.', image: 'assets/images/accommodation.jpg', categories: ['All','Looking for room','Offering a room','Shared apartment'] },
    rides: { title: 'Ride Sharing', icon: 'car', subtitle: 'Travel together, split the cost, and reduce your footprint.', image: 'assets/images/campus.jpg', categories: ['All','Daily commute','Weekend','Intercity','Event travel'] },
    gaming: { title: 'Gaming & Esports', icon: 'gamepad', subtitle: 'Find teammates, tournaments, and campus gaming communities.', image: 'assets/images/gaming.jpg', categories: ['All','Tournament','Team finder','Console','PC Gaming','Mobile Gaming'] },
    events: { title: 'Clubs & Events', icon: 'calendar', subtitle: 'Discover the people and moments that make campus memorable.', image: 'assets/images/events.jpg', categories: ['All','Academic','Technology','Arts','Sports','Social','Volunteering'] }
  };

  const seedListings = [
    {id:'m1',module:'marketplace',category:'Books',title:'Engineering Mathematics Collection',description:'Four carefully kept core textbooks with revision notes included.',price:'LKR 6,500',location:'University of Colombo',image:'assets/images/marketplace.jpg',owner:'Nimali Perera',created_at:'2026-08-23T08:20:00'},
    {id:'m2',module:'marketplace',category:'Electronics',title:'Scientific Calculator FX-991EX',description:'Original calculator in excellent condition with protective cover.',price:'LKR 8,900',location:'UCSC',image:'assets/images/electronics.jpg',owner:'Kavindu Silva',created_at:'2026-08-22T10:00:00'},
    {id:'m3',module:'marketplace',category:'Furniture',title:'Compact Study Desk & Chair',description:'Space-saving study set ideal for a boarding room.',price:'LKR 12,000',location:'Nugegoda',image:'assets/images/accommodation.jpg',owner:'Ayesha Fernando',created_at:'2026-08-21T13:00:00'},
    {id:'s1',module:'services',category:'Tutoring',title:'Advanced Level Mathematics Tutoring',description:'Friendly individual and small-group lessons led by an engineering undergraduate.',price:'From LKR 1,500/hr',location:'Online / Colombo',image:'assets/images/campus.jpg',owner:'Dilan Jayasinghe',created_at:'2026-08-23T06:00:00'},
    {id:'s2',module:'services',category:'Graphic Design',title:'Event Posters & Social Media Packs',description:'Fast, polished design packages for university clubs and student ventures.',price:'From LKR 2,500',location:'Remote',image:'assets/images/events.jpg',owner:'Maya Creative',created_at:'2026-08-20T06:00:00'},
    {id:'s3',module:'services',category:'Programming',title:'Web Development Mentoring',description:'Project guidance for HTML, CSS, JavaScript, PHP, React and Git.',price:'LKR 2,000/hr',location:'Online',image:'assets/images/electronics.jpg',owner:'Code Circle',created_at:'2026-08-18T06:00:00'},
    {id:'i1',module:'internships',category:'Technology',title:'Software Engineering Intern',description:'Join an agile product team and build customer-facing software with mentors.',price:'Paid · 6 months',location:'Colombo · Hybrid',image:'assets/images/internship.jpg',owner:'Dialog Axiata',created_at:'2026-08-23T05:00:00'},
    {id:'i2',module:'internships',category:'Marketing',title:'Digital Marketing Intern',description:'Create campaigns, analyze performance, and learn with a fast-growing team.',price:'Paid · 3 months',location:'Remote',image:'assets/images/events.jpg',owner:'Emerald Labs',created_at:'2026-08-21T05:00:00'},
    {id:'i3',module:'internships',category:'Finance',title:'Finance Operations Trainee',description:'Practical exposure to reporting, reconciliations, and financial operations.',price:'Paid · 6 months',location:'Colombo 02',image:'assets/images/internship.jpg',owner:'Sampath Finance',created_at:'2026-08-19T05:00:00'},
    {id:'a1',module:'accommodation',category:'Room',title:'Bright Furnished Room Near Campus',description:'Private room with Wi-Fi, desk, shared kitchen, and secure access.',price:'LKR 28,000/mo',location:'Colombo 07',image:'assets/images/accommodation.jpg',owner:'Ruwan Properties',created_at:'2026-08-23T04:00:00'},
    {id:'a2',module:'accommodation',category:'Apartment',title:'Two Bedroom Student Apartment',description:'Walkable location, furnished common area, and utility-friendly rent.',price:'LKR 68,000/mo',location:'Nawala',image:'assets/images/campus.jpg',owner:'HomeKey Lanka',created_at:'2026-08-19T04:00:00'},
    {id:'r1',module:'roommates',category:'Looking for room',title:'Looking for a Quiet Roommate',description:'Second-year computing student seeking a tidy shared apartment from September.',price:'Budget LKR 30,000',location:'Colombo / Nugegoda',image:'assets/images/accommodation.jpg',owner:'Sahan De Silva',created_at:'2026-08-22T04:00:00'},
    {id:'r2',module:'rides',category:'Daily commute',title:'Weekday Ride: Gampaha to Colombo',description:'Three seats available, leaving 6:30 AM and returning after lectures.',price:'LKR 450/trip',location:'Gampaha → Colombo',image:'assets/images/campus.jpg',owner:'Ishara Madushan',created_at:'2026-08-23T03:00:00'},
    {id:'g1',module:'gaming',category:'Tournament',title:'Inter-University Valorant Cup',description:'Five-player teams, knockout bracket, live stream, and campus championship prizes.',price:'Registration LKR 2,000',location:'UCSC Auditorium',image:'assets/images/gaming.jpg',owner:'UCSC Esports',created_at:'2026-08-23T02:00:00'},
    {id:'g2',module:'gaming',category:'Team finder',title:'Looking for Mobile Legends Teammates',description:'Friendly ranked squad seeking two reliable evening players.',price:'Free',location:'Online',image:'assets/images/gaming.jpg',owner:'Falcon Squad',created_at:'2026-08-20T02:00:00'},
    {id:'e1',module:'events',category:'Technology',title:'Campus Innovation & AI Summit',description:'Talks, demos, startup booths, workshops, and networking with industry leaders.',price:'Free for students',location:'BMICH · Colombo',image:'assets/images/events.jpg',owner:'IEEE Student Branch',created_at:'2026-08-23T01:00:00'},
    {id:'e2',module:'events',category:'Arts',title:'University Cultural Night 2026',description:'An evening of music, dance, theatre, and food celebrating campus diversity.',price:'LKR 1,000',location:'Nelum Pokuna',image:'assets/images/events.jpg',owner:'Arts Council',created_at:'2026-08-18T01:00:00'}
  ];

  const navBase = [
    ['home','home','Home'],['marketplace','shopping-bag','Marketplace'],['services','handshake','Student Services'],['internships','briefcase','Internships'],['accommodation','building','Accommodation'],['roommates','users','Roommate Finder'],['rides','car','Ride Sharing'],['gaming','gamepad','Gaming & Esports'],['events','calendar','Clubs & Events'],['announcements','megaphone','Announcements'],['messages','message-circle','Messages'],['notifications','bell','Notifications'],['saved','bookmark','Saved Items']
  ];

  const moduleIdsForRole = role => role === 'student' || role === 'admin'
    ? Object.keys(modules)
    : ['internships','accommodation'];
  const publishIdsForRole = role => role === 'student'
    ? ['marketplace','accommodation','services','events','rides','gaming']
    : role === 'company'
      ? ['internships','accommodation']
      : role === 'public'
        ? ['accommodation']
        : [];
  const navigationForRole = role => {
    if (role === 'admin') return [['admin','dashboard','Dashboard'],['admin-users','users','Users'],['admin-content','layers','Content'],['admin-notices','bell-ring','Opening Notices'],['announcements','megaphone','Announcements'],['notifications','bell','Notifications'],['admin-reports','flag','Reports & Safety'],['admin-support','lifebuoy','Support Tickets'],['admin-analytics','chart','Analytics'],['admin-audit','scroll','Audit Logs'],['admin-settings','settings','System Settings']];
    const allowed = role === 'student'
      ? ['home','marketplace','services','internships','accommodation','roommates','rides','gaming','events','announcements','messages','notifications','saved']
      : role === 'company'
        ? ['home','internships','accommodation','messages','notifications']
        : ['home','internships','accommodation','messages','notifications','saved'];
    return navBase.filter(([id]) => allowed.includes(id));
  };
  const pageAllowedForRole = page => {
    const common = ['profile','settings','about','support','messages','notifications'];
    if (user?.role === 'admin') return ['admin','admin-users','admin-content','admin-notices','admin-reports','admin-support','admin-analytics','admin-audit','admin-settings','announcements','notifications','profile','settings'].includes(page);
    const rolePages = user?.role === 'student'
      ? ['home','announcements','saved',...Object.keys(modules)]
      : user?.role === 'company'
        ? ['home','internships','accommodation']
        : ['home','internships','accommodation','saved'];
    return [...rolePages,...common].includes(page);
  };

  const initialState = () => ({
    saved: ['m1','i1'], theme: 'dark', compact: false, reducedMotion: false, textSize: 16, sidebarPinned: false, notificationPrefs: {},
    profile: { bio: 'Building meaningful university connections through TREVORA.', skills: ['Teamwork','Technology','Community'], university: '' },
    conversations: [
      {id:'c1',name:'Nimali Perera',role:'Student seller',messages:[{mine:false,text:'Hi! The mathematics book set is still available.',time:'09:30'},{mine:true,text:'Great — can I collect it tomorrow afternoon?',time:'09:34'}]},
      {id:'c2',name:'Dialog Careers',role:'Verified company',messages:[{mine:false,text:'Thanks for your internship application. We will be in touch soon.',time:'Yesterday'}]},
      {id:'c3',name:'TREVORA Support',role:'Support team',messages:[{mine:false,text:'Welcome! Message us whenever you need help using TREVORA.',time:'Mon'}]}
    ]
  });

  let user = null;
  let appState = initialState();
  let serverListings = [];
  let currentPage = 'home';
  let activeCategory = 'All';
  let activeSort = 'newest';
  let moduleSearch = '';
  let activeConversation = 'c1';
  let notificationFilter = 'all';
  let notificationStatus = 'all';
  let notificationSort = 'newest';
  let notificationSearch = '';
  let notificationRows = [];
  let unreadNotificationCount = 0;
  let notificationPoll = null;
  let profilePayload = null;
  let profileTab = 'details';
  let bookPath = [];
  let adminCache = {};
  let adminFilters = { q:'', role:'all', status:'all', module:'all', sort:'newest' };
  let adminNoticeFilter = 'all';
  let authMode = 'login';
  let authRole = 'student';
  let saveTimer = null;

  async function request(url, options = {}) {
    const settings = { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', ...(options.headers || {}) } };
    if (settings.body && !(settings.body instanceof FormData) && typeof settings.body !== 'string') {
      settings.headers['Content-Type'] = 'application/json';
      settings.body = JSON.stringify(settings.body);
    }
    if (settings.method && settings.method !== 'GET') settings.headers['X-CSRF-Token'] = csrf;
    const response = await fetch(url, settings);
    const payload = await response.json().catch(() => ({ error: 'The server returned an unexpected response.' }));
    if (!response.ok) throw new Error(payload.error || 'Request could not be completed.');
    return payload;
  }

  function toast(message, type = 'success') {
    const item = document.createElement('div');
    item.className = `toast ${type}`;
    item.textContent = message;
    $('#toastRoot').append(item);
    setTimeout(() => item.remove(), 3800);
  }

  function showScreen(name) {
    $('#noticeScreen').classList.toggle('hidden', name !== 'notice');
    $('#authScreen').classList.toggle('hidden', name !== 'auth');
    $('#appShell').classList.toggle('hidden', name !== 'app');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function loadNotice() {
    try {
      const data = await request(endpoints.notices);
      if (data.notice) {
        $('#noticeTitle').textContent = data.notice.title;
        $('#noticeLabel').textContent = data.notice.notice_type || 'Important notice';
        $('#noticeDate').textContent = new Date(data.notice.published_at).toLocaleDateString(undefined, { month:'short', day:'numeric', year:'numeric' });
        $('#noticeBody').innerHTML = safe(data.notice.message).split(/\n{2,}/).map(line => `<p>${line.replace(/\n/g,'<br>')}</p>`).join('');
      }
    } catch (error) {
      console.warn(error.message);
    }
  }

  async function detectSession() {
    try {
      const data = await request(endpoints.auth);
      user = data.user;
    } catch (error) {
      user = null;
    }
  }

  function setAuthMode(mode) {
    authMode = mode;
    $$('[data-auth-tab]').forEach(button => button.classList.toggle('active', button.dataset.authTab === mode));
    $('#registerFields').classList.toggle('hidden', mode !== 'register');
    $('#confirmWrap').classList.toggle('hidden', mode !== 'register');
    $('#forgotPasswordWrap').classList.toggle('hidden', mode !== 'login');
    $('#authRoleLegend').classList.toggle('hidden', mode !== 'register');
    $('.role-picker').classList.toggle('hidden', mode !== 'register');
    $('#authRoleLegend').textContent = 'CREATE ACCOUNT AS';
    $('#authTitle').textContent = mode === 'login' ? 'Welcome back' : 'Join TREVORA';
    $('#authSubtitle').textContent = mode === 'login' ? 'Your account access is detected automatically.' : 'Create your trusted university profile.';
    $('#authSubmit').innerHTML = mode === 'login' ? 'Sign in securely <span>→</span>' : 'Create my account <span>→</span>';
    $('#authPassword').autocomplete = mode === 'login' ? 'current-password' : 'new-password';
    $('#authPassword').type = 'password';
    const passwordToggle = $('[data-action="toggle-password"]');
    if (passwordToggle) { passwordToggle.textContent = 'Show'; passwordToggle.setAttribute('aria-label','Show password'); }
    $('#authPassword').minLength = 8;
    $('#authName').required = mode === 'register';
    $('#authConfirm').required = mode === 'register';
    $('#authError').textContent = '';
  }

  function setRole(role) {
    authRole = role;
    $$('.role-picker [data-role]').forEach(button => button.classList.toggle('active', button.dataset.role === role));
    $('#universityField').classList.toggle('hidden', role !== 'student');
  }

  async function handleAuth(event) {
    event.preventDefault();
    const submit = $('#authSubmit');
    const email = $('#authEmail').value.trim();
    const password = $('#authPassword').value;
    $('#authError').textContent = '';
    if (authMode === 'register' && password !== $('#authConfirm').value) {
      $('#authError').textContent = 'Passwords do not match.';
      return;
    }
    submit.disabled = true;
    submit.textContent = authMode === 'login' ? 'Signing in…' : 'Creating account…';
    try {
      const body = { action: authMode, email, password };
      if (authMode === 'register') body.role = authRole;
      if (authMode === 'register') body.profile = { name: $('#authName').value.trim(), ...(authRole === 'student' ? { university: $('#authUniversity').value.trim() } : {}) };
      const data = await request(endpoints.auth, { method:'POST', body });
      if (data.csrf) csrf = data.csrf;
      user = data.user;
      submit.textContent = user.role === 'admin' ? 'Administrator verified · loading…' : 'Role verified · loading home…';
      await new Promise(resolve => setTimeout(resolve, 180));
      await enterApp();
      toast(authMode === 'login' ? `Welcome back — ${titleCase(user.role)} access verified.` : 'Your TREVORA account is ready.');
    } catch (error) {
      $('#authError').textContent = error.message;
    } finally {
      submit.disabled = false;
      submit.innerHTML = authMode === 'login' ? 'Sign in securely <span>→</span>' : 'Create my account <span>→</span>';
    }
  }

  function openForgotPassword() {
    const email = $('#authEmail')?.value.trim() || '';
    $('#modalRoot').innerHTML = `<div class="modal-backdrop" data-action="close-modal"><form id="forgotPasswordForm" class="modal" role="dialog" aria-modal="true" aria-labelledby="forgotPasswordTitle"><header class="modal-head"><div><span class="eyebrow">Account recovery</span><h2 id="forgotPasswordTitle">Forgot your password?</h2><p>Record a secure recovery request for your TREVORA account.</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close password recovery">${icon('x')}</button></header><label>Email address<input id="forgotPasswordEmail" type="email" required autocomplete="email" value="${safe(email)}" placeholder="name@example.com"></label><p id="forgotPasswordError" class="form-error" role="alert"></p><div class="modal-actions"><button class="button secondary" data-action="close-modal" type="button">Cancel</button><button class="button primary" type="submit">Request recovery</button></div></form></div>`;
    requestAnimationFrame(() => $('#forgotPasswordEmail')?.focus());
  }

  async function enterApp() {
    showScreen('app');
    const [stateResult, listingsResult, profileResult, notificationResult] = await Promise.allSettled([request(endpoints.state), request(endpoints.listings), request(endpoints.profile), request(`${endpoints.notifications}?limit=1`)]);
    if (stateResult.status === 'fulfilled' && stateResult.value.state) appState = { ...initialState(), ...stateResult.value.state };
    if (listingsResult.status === 'fulfilled') serverListings = listingsResult.value.listings || [];
    if (profileResult.status === 'fulfilled') { profilePayload = profileResult.value; user = profileResult.value.profile; }
    if (notificationResult.status === 'fulfilled') unreadNotificationCount = notificationResult.value.unreadCount || 0;
    applyPreferences();
    buildNavigation();
    updateIdentity();
    const route = new URLSearchParams(location.search);
    const requestedPage = route.get('page') || '';
    if (user?.role === 'admin' && requestedPage === 'admin-content' && Object.keys(modules).includes(route.get('module'))) adminFilters.module = route.get('module');
    const initialPage = requestedPage && pageAllowedForRole(requestedPage) ? requestedPage : (user?.role === 'admin' ? 'admin' : 'home');
    navigate(initialPage);
    const createModule = route.get('create') || '';
    if (createModule && publishIdsForRole(user?.role).includes(createModule)) setTimeout(() => openCreate(createModule), 160);
    clearInterval(notificationPoll);
    notificationPoll = setInterval(loadNotificationBadge, 30000);
    if (stateResult.status === 'rejected' || listingsResult.status === 'rejected' || profileResult.status === 'rejected') toast('Some live data is temporarily unavailable. Demo content is still ready.', 'error');
  }

  function applyPreferences() {
    document.documentElement.dataset.theme = appState.theme || 'dark';
    document.documentElement.style.setProperty('--font-size', `${Number(appState.textSize) || 16}px`);
    document.body.classList.toggle('compact-mode', !!appState.compact);
    document.body.classList.toggle('reduced-motion', !!appState.reducedMotion);
    $('#sidebar').classList.toggle('pinned', !!appState.sidebarPinned);
    $('#appShell').classList.toggle('sidebar-pinned', !!appState.sidebarPinned);
  }

  function updateIdentity() {
    const name = profilePayload?.profile?.name || user?.name || 'TREVORA User';
    $('#topName').textContent = name;
    $('#topRole').textContent = user?.role || 'Member';
    $('#avatar').textContent = name.trim().charAt(0).toUpperCase() || 'T';
    const createButton=$('#createBtn');if(createButton)createButton.innerHTML=user?.role==='admin'?`${icon('bell-ring')}<span class="desktop-label">Notice</span>`:`${icon('circle-plus')}<span class="desktop-label">Create</span>`;
    $('.topbar [data-nav="messages"]')?.classList.toggle('hidden',user?.role==='admin');
    $('.app-footer')?.classList.toggle('hidden',user?.role==='admin');
    const compactUnread = unreadNotificationCount > 9 ? '9+' : String(unreadNotificationCount);
    $('#notificationBadge').textContent = compactUnread;
    $('#notificationBadge').classList.toggle('hidden', unreadNotificationCount === 0);
    $$('[data-nav-badge="notifications"]').forEach(node => { node.textContent=compactUnread;node.classList.toggle('hidden',unreadNotificationCount===0); });
    $('#messageBadge').classList.toggle('hidden', !appState.conversations.length);
    $$('[data-nav-badge="messages"]').forEach(node => { node.textContent=appState.conversations.length>9?'9+':appState.conversations.length; });
  }

  function buildNavigation() {
    const items = navigationForRole(user?.role);
    const brand = $('.side-brand');
    if (brand) brand.dataset.nav = user?.role === 'admin' ? 'admin' : 'home';
    $('#mainNav').innerHTML = items.map(([id,iconName,label]) => {
      const panelAction = id === 'notifications' ? ' data-action="open-notifications"' : '';
      const navAttribute = id === 'notifications' ? '' : ` data-nav="${id}"`;
      const badge = id === 'messages' ? '<span class="nav-badge" data-nav-badge="messages">0</span>' : id === 'notifications' ? '<span class="nav-badge" data-nav-badge="notifications">0</span>' : '';
      return `<button${navAttribute}${panelAction} data-tooltip="${safe(label)}" type="button" title="${safe(label)}" aria-label="${safe(label)}"><span class="nav-icon">${icon(iconName)}</span><span class="nav-label">${safe(label)}</span>${badge}</button>`;
    }).join('');
    $('#sideBottom').innerHTML = user?.role === 'admin' ? `
      <button class="account-item" data-action="open-profile" data-tooltip="Admin Profile" type="button" title="Admin Profile" aria-label="Open admin profile"><span class="nav-icon">${icon('user')}</span><span class="nav-label">Admin Profile</span></button>
      <button data-nav="settings" data-tooltip="Appearance" type="button" title="Appearance" aria-label="Appearance settings"><span class="nav-icon">${icon('settings')}</span><span class="nav-label">Appearance</span></button>
      <button data-action="logout" data-tooltip="Sign out" type="button" title="Sign out" aria-label="Sign out"><span class="nav-icon">${icon('logout')}</span><span class="nav-label">Sign out</span></button>` : `
      <button data-nav="about" data-tooltip="About" type="button" title="About" aria-label="About"><span class="nav-icon">${icon('info')}</span><span class="nav-label">About</span></button>
      <button data-nav="support" data-tooltip="Contact & Support" type="button" title="Contact & Support" aria-label="Contact and Support"><span class="nav-icon">${icon('phone')}</span><span class="nav-label">Contact & Support</span></button>
      <button class="account-item" data-action="open-profile" data-tooltip="Profile" type="button" title="Profile" aria-label="Open profile"><span class="nav-icon">${icon('user')}</span><span class="nav-label">Profile</span></button>
      <button data-nav="settings" data-tooltip="Settings" type="button" title="Settings" aria-label="Settings"><span class="nav-icon">${icon('settings')}</span><span class="nav-label">Settings</span></button>
      <button data-action="logout" data-tooltip="Sign out" type="button" title="Sign out" aria-label="Sign out"><span class="nav-icon">${icon('logout')}</span><span class="nav-label">Sign out</span></button>`;
    updateIdentity();
  }

  async function loadNotificationBadge() {
    if (!user) return;
    try { const data=await request(`${endpoints.notifications}?limit=1`); const previous=unreadNotificationCount; unreadNotificationCount=data.unreadCount||0;updateIdentity(); if(unreadNotificationCount>previous)toast('You have a new notification.'); }
    catch(error){ console.warn(error.message); }
  }

  function saveState() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(async () => {
      try { await request(endpoints.state, { method:'PUT', body:{ state:appState } }); }
      catch (error) { toast('Your latest local change could not be synced.', 'error'); }
    }, 500);
  }

  const allListings = () => [...serverListings, ...seedListings];
  const listingById = id => allListings().find(item => String(item.id) === String(id));
  const fallbackImage = module => modules[module]?.image || 'assets/images/campus.jpg';
  const imageMarkup = (item, alt = item.title) => `<img src="${safe(item.image || fallbackImage(item.module))}" alt="${safe(alt)}" loading="lazy" onerror="this.onerror=null;this.src='${fallbackImage(item.module)}'">`;

  function setMobileMenu(open) {
    const sidebar = $('#sidebar');
    const trigger = $('#mobileMenu');
    if (!sidebar || !trigger) return;
    sidebar.classList.toggle('mobile-open', open);
    trigger.setAttribute('aria-expanded', String(open));
    trigger.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    document.body.classList.toggle('mobile-menu-open', open);
  }

  function navigate(page) {
    if (user?.role === 'admin' && page === 'home') page = 'admin';
    if (!pageAllowedForRole(page)) {
      toast('This section is not available for your account role.', 'error');
      page = user?.role === 'admin' ? 'admin' : 'home';
    }
    if (page === 'profile') return openProfilePanel('details');
    if (page === 'notifications') return openNotificationPanel();
    if(page!==currentPage&&page.startsWith('admin-')){adminFilters={q:'',role:'all',status:'all',module:'all',sort:'newest'};adminNoticeFilter='all';}
    currentPage = page;
    activeCategory = 'All';
    bookPath = [];
    $$('[data-nav]').forEach(button => button.classList.toggle('active', button.dataset.nav === page));
    setMobileMenu(false);
    if (page === 'home') renderHome();
    else if (modules[page]) renderModule(page);
    else if (page === 'messages') renderMessages();
    else if (page === 'saved') renderSaved();
    else if (page === 'settings') renderSettings();
    else if (page === 'support') renderSupport();
    else if (page === 'about') renderAbout();
    else if (page === 'admin' && user?.role === 'admin') renderAdmin();
    else if (page === 'admin-users' && user?.role === 'admin') renderAdminUsers();
    else if (page === 'admin-content' && user?.role === 'admin') renderAdminContent();
    else if (page === 'admin-notices' && user?.role === 'admin') renderAdminNotices();
    else if (page === 'admin-reports' && user?.role === 'admin') renderAdminReports();
    else if (page === 'admin-support' && user?.role === 'admin') renderAdminSupport();
    else if (page === 'admin-analytics' && user?.role === 'admin') renderAdminAnalytics();
    else if (page === 'admin-audit' && user?.role === 'admin') renderAdminAudit();
    else if (page === 'admin-settings' && user?.role === 'admin') renderAdminSettings();
    else if (page === 'announcements') user?.role === 'admin' ? renderAnnouncements() : renderPublicAnnouncements();
    else renderHome();
    const adminTitles={admin:'Dashboard','admin-users':'Users','admin-content':'Content','admin-notices':'Opening Notices','admin-reports':'Reports & Safety','admin-support':'Support Tickets','admin-analytics':'Analytics','admin-audit':'Audit Logs','admin-settings':'System Settings'};
    $('#topPageTitle').textContent = modules[page]?.title || adminTitles[page] || titleCase(page);
    $('#mainContent').focus({preventScroll:true});
    window.scrollTo({top:0,behavior:'smooth'});
  }

  function pageHead(title, subtitle, action = '') {
    return `<header class="page-head"><div><span class="eyebrow">TREVORA ecosystem</span><h1>${safe(title)}</h1><p>${safe(subtitle)}</p></div>${action}</header>`;
  }

  function renderHome() {
    const name = (appState.profile?.name || user?.name || 'there').split(' ')[0];
    const visibleModules = moduleIdsForRole(user?.role);
    const quick = visibleModules.map((id,index) => { const module=modules[id]; return `<button class="quick-card" data-nav="${id}" type="button" style="--card-accent:${index % 2 ? '#d69b28' : '#0a8e87'}"><span class="q-icon">${icon(module.icon)}</span><h3>${module.title}</h3><p>${module.subtitle}</p></button>`; }).join('');
    const recommended = allListings().filter(item=>visibleModules.includes(item.module)).slice(0,4);
    const primaryTarget = user?.role === 'student' ? 'marketplace' : 'internships';
    const roleIntro = user?.role === 'company' ? 'Manage trusted opportunities, accommodation, messages, and applicant activity.' : user?.role === 'public' ? 'Discover internships and trusted accommodation with your common account tools.' : 'Explore opportunities, useful services, trusted listings, and a stronger university community.';
    const communityCopy = user?.role === 'company' ? 'Publish an internship or accommodation listing and stay close to applicant conversations.' : user?.role === 'public' ? 'Save useful opportunities, compare accommodation, and contact providers safely.' : 'Share a useful listing, invite a roommate, offer a ride, or help another student with a skill.';
    $('#mainContent').innerHTML = `
      <section class="hero"><div class="hero-content"><span class="eyebrow">Good to see you, ${safe(name)}</span><h1>Your Campus. Your Community.<br>Your TREVORA.</h1><p>${safe(roleIntro)}</p><div class="hero-actions"><button class="button primary" data-nav="${primaryTarget}" type="button">Start exploring →</button><button class="button secondary" data-nav="profile" type="button">Complete profile</button></div></div></section>
      <div class="section-title"><h2>Quick access</h2><p>Everything you need, one tap away</p></div><section class="quick-grid">${quick}</section>
      <div class="section-title"><h2>Your TREVORA</h2><p>A live overview of your community</p></div><section class="stats-grid"><div class="stat-card"><span class="stat-icon">${icon('bookmark')}</span><div><strong>${appState.saved.length}</strong><span>Saved items</span></div></div><div class="stat-card"><span class="stat-icon">${icon('message-circle')}</span><div><strong>${appState.conversations.length}</strong><span>Conversations</span></div></div><div class="stat-card"><span class="stat-icon">${icon('bell')}</span><div><strong>${unreadNotificationCount}</strong><span>New updates</span></div></div><div class="stat-card"><span class="stat-icon">${icon('check')}</span><div><strong>Active</strong><span>${titleCase(user?.role)} account</span></div></div></section>
      <div class="section-title"><h2>Recommended today</h2><p>Fresh opportunities selected for you</p><button class="mini-action" data-nav="saved" type="button">View saved</button></div>
      <section class="two-column"><div class="panel feature-list">${recommended.map(featureRow).join('')}</div><aside class="panel"><span class="eyebrow">Community pulse</span><h2 style="margin-top:10px">Make campus life easier together.</h2><p style="color:var(--muted)">${safe(communityCopy)}</p>${publishIdsForRole(user?.role).length?'<button class="button primary wide" data-action="open-create" type="button">Create something useful</button>':''}</aside></section>`;
  }

  function featureRow(item) {
    return `<div class="feature-row">${imageMarkup(item)}<div><span class="tag">${safe(modules[item.module]?.title || item.module)}</span><h3>${safe(item.title)}</h3><p>${safe(item.location || item.owner)}</p></div><button class="mini-action" data-details="${safe(item.id)}" type="button">View</button></div>`;
  }

  const categoryIcon = (moduleId, category) => {
    const map = {All:'grid',Books:'book-open',Electronics:'monitor',Furniture:'armchair',Fashion:'users',Sports:'trophy',Other:'layers',Tutoring:'graduation-cap',Programming:'code','Graphic Design':'pencil',Photography:'camera',Printing:'printer','Video Editing':'monitor',Technology:'monitor',Business:'briefcase',Engineering:'settings',Design:'pencil',Marketing:'megaphone',Finance:'chart',Room:'building',Apartment:'building',House:'home',Boarding:'building','Daily commute':'car',Weekend:'calendar',Intercity:'car','Event travel':'calendar',Tournament:'trophy','Team finder':'users',Console:'gamepad','PC Gaming':'monitor','Mobile Gaming':'gamepad',Academic:'graduation-cap',Arts:'star',Social:'users',Volunteering:'handshake'};
    return map[category] || modules[moduleId]?.icon || 'grid';
  };

  function moduleCategoryCards(moduleId, config) {
    const list = allListings().filter(item => item.module === moduleId);
    return `<section class="module-category-grid" aria-label="${safe(config.title)} categories">${config.categories.map(category => {
      const count = category === 'All' ? list.length : list.filter(item => item.category === category).length;
      const description = category === 'All' ? `Explore every ${config.title.toLowerCase()} listing` : `Browse ${category.toLowerCase()} opportunities`;
      return `<button class="module-category-card ${category===activeCategory?'active':''}" data-category="${safe(category)}" type="button" aria-pressed="${category===activeCategory}"><span class="module-category-icon">${icon(categoryIcon(moduleId,category))}</span><span><strong>${safe(category)}</strong><small>${safe(description)}</small></span><b>${count}</b></button>`;
    }).join('')}</section>`;
  }

  function renderModule(moduleId) {
    const config = modules[moduleId];
    const canPublish = publishIdsForRole(user?.role).includes(moduleId);
    if (moduleId === 'marketplace' && activeCategory === 'Books') return renderBookFinder();
    let list = allListings().filter(item => item.module === moduleId);
    const query = moduleSearch.trim().toLowerCase();
    if (activeCategory !== 'All') list = list.filter(item => item.category === activeCategory);
    if (query) list = list.filter(item => `${item.title} ${item.description} ${item.location} ${item.category}`.toLowerCase().includes(query));
    if (activeSort === 'price-low') list.sort((a,b) => parseFloat(String(a.price).replace(/[^0-9.]/g,'')) - parseFloat(String(b.price).replace(/[^0-9.]/g,'')));
    if (activeSort === 'title') list.sort((a,b) => a.title.localeCompare(b.title));
    if (activeSort === 'newest') list.sort((a,b) => new Date(b.created_at) - new Date(a.created_at));
    const count = list.length;
    $('#mainContent').innerHTML = `${pageHead(config.title, config.subtitle, canPublish ? `<button class="button primary" data-action="open-create" data-module="${moduleId}" type="button">＋ Create</button>` : '')}
      ${moduleCategoryCards(moduleId,config)}
      <div class="toolbar module-toolbar"><div class="search-box"><input id="moduleSearch" type="search" value="${safe(moduleSearch)}" placeholder="Search ${safe(config.title)}…" aria-label="Search ${safe(config.title)}"></div><select id="sortSelect" aria-label="Sort listings"><option value="newest" ${activeSort==='newest'?'selected':''}>Newest first</option><option value="title" ${activeSort==='title'?'selected':''}>A–Z</option><option value="price-low" ${activeSort==='price-low'?'selected':''}>Price: low first</option></select></div>
      <div class="section-title"><h2>${activeCategory === 'All' ? 'Explore all' : safe(activeCategory)}</h2><p>${count} ${count===1?'result':'results'}</p></div>
      <section class="listing-grid">${count ? list.map(listingCard).join('') : `<div class="empty-state"><span>⌕</span><h3>No matching listings yet</h3><p>Try another filter${canPublish?' or create the first one':'.'}.</p>${canPublish?`<button class="button primary" data-action="open-create" data-module="${moduleId}" type="button">Create listing</button>`:''}</div>`}</section>`;
  }

  function listingCard(item) {
    const saved = appState.saved.includes(String(item.id));
    return `<article class="listing-card"><div class="listing-image">${imageMarkup(item)}<span class="tag gold">${safe(item.category || 'Featured')}</span><button class="save-btn ${saved?'saved':''}" data-save="${safe(item.id)}" type="button" aria-label="${saved?'Remove from saved':'Save item'}">${saved?'♥':'♡'}</button></div><div class="listing-content"><h3>${safe(item.title)}</h3><div class="listing-meta"><span>◉ ${safe(item.location || 'Campus-wide')}</span><span>• ${safe(item.owner || 'Member')}</span></div><p>${safe(item.description)}</p><div class="card-bottom"><span class="price">${safe(item.price || 'Contact')}</span><button class="mini-action" data-details="${safe(item.id)}" type="button">View details</button></div></div></article>`;
  }

  const bookLevels = [
    {title:'Choose your university',items:['University of Colombo','University of Moratuwa','University of Kelaniya','University of Sri Jayewardenepura','University of Jaffna','Open University of Sri Lanka']},
    {title:'Choose your faculty',items:['Computing','Engineering','Management','Science','Arts','Medicine']},
    {title:'Choose your semester',items:['Year 1 · Semester 1','Year 1 · Semester 2','Year 2 · Semester 1','Year 2 · Semester 2','Year 3 · Semester 1','Year 3 · Semester 2']},
    {title:'Choose your subject',items:['Mathematics','Programming','Database Systems','Economics','Business Law','Academic English']}
  ];

  function renderBookFinder() {
    const level = bookPath.length;
    if (level >= bookLevels.length) {
      const books = allListings().filter(item => item.module === 'marketplace' && item.category === 'Books');
      $('#mainContent').innerHTML = `${pageHead('Academic Books', 'Books matched to your course path.')}${bookBreadcrumb()}<div class="section-title"><h2>${safe(bookPath.at(-1))}</h2><p>${books.length} available books</p></div><section class="listing-grid">${books.map(listingCard).join('')}</section>`;
      return;
    }
    const step = bookLevels[level];
    $('#mainContent').innerHTML = `${pageHead('Find the right book', 'Follow your academic path for precise, relevant results.')}${bookBreadcrumb()}<section class="panel"><span class="eyebrow">Step ${level+1} of ${bookLevels.length}</span><h2 style="margin:9px 0 18px">${step.title}</h2><div class="category-grid">${step.items.map((item,index)=>`<button class="category-card" data-book-choice="${safe(item)}" type="button"><span>${['🏛','▦','◫','▤'][level]}</span><h3>${safe(item)}</h3><p>${level===0?'Browse faculties and books':level===1?'Browse academic semesters':level===2?'Browse subjects':'View available books'} →</p></button>`).join('')}</div></section>`;
  }

  function bookBreadcrumb() {
    return `<div class="category-path"><button data-book-reset type="button">Marketplace</button><span>›</span><button data-book-reset type="button">Books</button>${bookPath.map((item,index)=>`<span>›</span><button data-book-index="${index}" type="button">${safe(item)}</button>`).join('')}</div>`;
  }

  function renderSaved() {
    const list = allListings().filter(item => appState.saved.includes(String(item.id)));
    $('#mainContent').innerHTML = `${pageHead('Saved items','Everything you bookmarked, ready when you are.')}<section class="listing-grid">${list.length?list.map(listingCard).join(''):'<div class="empty-state"><span>♡</span><h3>Nothing saved yet</h3><p>Tap the heart on any listing to keep it here.</p><button class="button primary" data-nav="marketplace" type="button">Explore marketplace</button></div>'}</section>`;
  }

  function renderMessages() {
    const query = ($('#conversationSearch')?.value || '').toLowerCase();
    const conversations = appState.conversations.filter(item => item.name.toLowerCase().includes(query));
    let active = appState.conversations.find(item => item.id === activeConversation) || appState.conversations[0];
    if (!active) active = {name:'No conversation selected',role:'',messages:[]};
    $('#mainContent').innerHTML = `${pageHead('Messages','Keep every campus conversation in one secure place.')}<section class="messages-layout"><aside class="conversation-list"><input id="conversationSearch" type="search" placeholder="Search conversations…" value="${safe(query)}"><div class="conversation-strip">${conversations.map(item=>`<button class="conversation ${item.id===activeConversation?'active':''}" data-conversation="${item.id}" type="button"><span class="avatar">${safe(item.name[0])}</span><div><strong>${safe(item.name)}</strong><small>${safe(item.messages.at(-1)?.text || item.role)}</small></div></button>`).join('')}</div></aside><div class="chat-pane"><header class="chat-head"><span class="avatar">${safe(active.name[0] || 'T')}</span><div><strong>${safe(active.name)}</strong><small>${safe(active.role || 'Online')}</small></div></header><div class="chat-messages">${active.messages.map(message=>`<div class="bubble ${message.mine?'mine':''}">${safe(message.text)}<time>${safe(message.time)}</time></div>`).join('')}</div><form id="chatForm" class="chat-compose"><input id="chatInput" type="text" placeholder="Write a message…" required><button type="submit">Send</button></form></div></section>`;
    requestAnimationFrame(()=>{const pane=$('.chat-messages'); if(pane)pane.scrollTop=pane.scrollHeight;});
  }

  const notificationIcon = type => ({message:'message-circle',marketplace:'shopping-bag',service:'handshake',internship:'briefcase',accommodation:'building',roommate:'users',ride:'car',gaming:'gamepad',event:'calendar',announcement:'megaphone',review:'star',report:'flag',system:'info'}[type] || 'info');
  const roleNotificationTypes = () => user?.role === 'student'
    ? [['all','All'],['message','Messages'],['marketplace','Marketplace'],['service','Services'],['internship','Internships'],['accommodation','Accommodation'],['ride','Rides'],['gaming','Gaming'],['event','Events'],['announcement','Announcements'],['system','System']]
    : user?.role === 'company'
      ? [['all','All'],['message','Messages'],['internship','Applicants'],['accommodation','Accommodation'],['review','Reviews'],['report','Reports'],['system','System']]
      : [['all','All'],['message','Messages'],['accommodation','Accommodation'],['review','Reviews'],['report','Reports'],['system','System']];

  function openNotificationPanel() {
    $('#modalRoot').innerHTML = `<div class="modal-backdrop panel-backdrop" data-action="close-modal"><section class="modal notification-panel" role="dialog" aria-modal="true" aria-labelledby="notificationPanelTitle"><header class="notification-panel-head"><span class="notification-type-icon">${icon('bell')}</span><div><h2 id="notificationPanelTitle">Notifications</h2><p>Loading your latest updates…</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close notifications">${icon('x')}</button></header><div class="notification-loading"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div></section></div>`;
    loadNotifications();
  }

  async function loadNotifications() {
    try {
      const query = new URLSearchParams({type:notificationFilter,status:notificationStatus,sort:notificationSort,search:notificationSearch,limit:'40'});
      const data = await request(`${endpoints.notifications}?${query}`);
      notificationRows = data.notifications || [];
      unreadNotificationCount = data.unreadCount || 0;
      updateIdentity();
      renderNotificationPanel();
    } catch (error) {
      toast(error.message,'error');
      closeModal();
    }
  }

  function notificationGroup(date) {
    const value = new Date(date), now = new Date();
    if (value.toDateString() === now.toDateString()) return 'Today';
    const yesterday = new Date(now); yesterday.setDate(now.getDate()-1);
    if (value.toDateString() === yesterday.toDateString()) return 'Yesterday';
    return 'Earlier';
  }

  function renderNotificationPanel() {
    const grouped = {Today:[],Yesterday:[],Earlier:[]};
    notificationRows.forEach(item => grouped[notificationGroup(item.created_at)].push(item));
    const list = Object.entries(grouped).filter(([,items])=>items.length).map(([group,items])=>`<div class="notification-group-title">${group}</div>${items.map(notificationRow).join('')}`).join('');
    $('#modalRoot').innerHTML = `<div class="modal-backdrop panel-backdrop" data-action="close-modal"><section class="modal notification-panel" role="dialog" aria-modal="true" aria-labelledby="notificationPanelTitle"><header class="notification-panel-head"><span class="notification-type-icon">${icon('bell')}</span><div><h2 id="notificationPanelTitle">Notifications</h2><p>${unreadNotificationCount} unread · database synchronized</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close notifications">${icon('x')}</button></header><div class="notification-tools"><div class="filter-chips">${roleNotificationTypes().map(([id,label])=>`<button class="chip ${notificationFilter===id?'active':''}" data-notification-filter="${id}" type="button">${safe(label)}</button>`).join('')}</div><div class="notification-search-row"><input id="notificationSearch" type="search" value="${safe(notificationSearch)}" placeholder="Search notifications…"><select id="notificationStatus"><option value="all" ${notificationStatus==='all'?'selected':''}>All status</option><option value="unread" ${notificationStatus==='unread'?'selected':''}>Unread only</option><option value="read" ${notificationStatus==='read'?'selected':''}>Read only</option></select><select id="notificationSort"><option value="newest" ${notificationSort==='newest'?'selected':''}>Newest</option><option value="oldest" ${notificationSort==='oldest'?'selected':''}>Oldest</option></select></div></div><div class="notification-list">${list || `<div class="notification-empty"><div><span>${icon('check')}</span><h3>${notificationStatus==='unread'?'No unread notifications':'No notifications yet'}</h3><p>You are all caught up.</p>${notificationStatus==='unread'?'<button class="button secondary" data-action="view-all-notifications" type="button">View all</button>':''}</div></div>`}</div><footer class="notification-panel-actions"><span style="margin-right:auto;color:var(--muted);font-size:.68rem">Updates refresh automatically</span><button class="button secondary" data-action="mark-all-read" type="button" ${unreadNotificationCount===0?'disabled':''}>${icon('check')} Mark all read</button></footer></section></div>`;
  }

  function notificationRow(item) {
    const read = Number(item.is_read) === 1;
    return `<article class="notification-row ${read?'':'unread'} priority-${safe(item.priority)}" data-open-notification="${item.id}" tabindex="0" role="button" aria-label="Open ${safe(item.title)}"><span class="notification-type-icon">${icon(notificationIcon(item.type))}</span><div class="notification-copy"><strong>${safe(item.title)}</strong><p>${safe(item.message)}</p><span class="notification-meta">${safe(titleCase(item.related_module || item.type))} · ${safe(relativeTime(item.created_at))}</span></div><div class="notification-menu"><button data-notification-action="${read?'mark_unread':'mark_read'}" data-id="${item.id}" type="button" title="${read?'Mark unread':'Mark read'}" aria-label="${read?'Mark unread':'Mark read'}">${icon(read?'bell':'check')}</button></div></article>`;
  }

  async function updateNotification(id, action) {
    try { const data=await request(endpoints.notifications,{method:'POST',body:{id:Number(id),action}});unreadNotificationCount=data.unreadCount||0;await loadNotifications(); }
    catch(error){toast(error.message,'error');}
  }

  async function markAllNotificationsRead() {
    try { await request(endpoints.notifications,{method:'POST',body:{action:'mark_all_read'}});unreadNotificationCount=0;await loadNotifications();toast('All notifications marked as read.'); }
    catch(error){toast(error.message,'error');}
  }

  async function openNotificationTarget(id) {
    const item=notificationRows.find(row=>String(row.id)===String(id));
    if(!item)return;
    if(Number(item.is_read)!==1){try{const result=await request(endpoints.notifications,{method:'POST',body:{id:Number(item.id),action:'mark_read'}});unreadNotificationCount=result.unreadCount||0;updateIdentity();}catch(error){console.warn(error.message);}}
    closeModal();
    const target=String(item.target||'').split(':');
    if(target[0]==='messages'){if(target[1])activeConversation=target[1];navigate('messages');return;}
    if(modules[target[0]]){navigate(target[0]);if(target[1])setTimeout(()=>openDetails(target[1]),0);return;}
    if(target[0]==='profile'){openProfilePanel(target[1]||'details');return;}
    navigate(target[0]||item.related_module||'home');
  }

  async function openProfilePanel(tab='details') {
    profileTab=tab;
    $('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><section class="modal profile-panel" role="dialog" aria-modal="true" aria-labelledby="profilePanelTitle"><header class="profile-panel-head"><span class="notification-type-icon">${icon('user')}</span><div><h2 id="profilePanelTitle">Profile Control Center</h2><p>Loading secure account information…</p></div><button class="modal-close" data-action="close-modal" type="button">${icon('x')}</button></header><div class="profile-panel-body profile-skeleton"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div></section></div>`;
    try { profilePayload=await request(endpoints.profile);user=profilePayload.profile;updateIdentity();renderProfilePanel(); }
    catch(error){toast(error.message,'error');closeModal();}
  }

  function profilePhoto(account) {
    const photo=account.profile?.photo;
    return photo?`<span class="profile-photo"><img src="${safe(photo)}" alt="${safe(account.name)}" onerror="this.parentElement.textContent='${safe(account.name[0]||'T')}'"></span>`:`<span class="profile-photo">${safe(account.name[0]||'T')}</span>`;
  }

  function renderProfilePanel() {
    const account=profilePayload.profile,details=account.profile||{};
    const organization=user.role==='company'?(details.companyName||'Company profile'):(details.university||'University community member');
    const tabs=[['details','My Details'],['content','My Content'],['activity','Activity'],['saved','Saved Items'],['reviews','Reviews'],['settings','Settings'],['security','Security']];
    $('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><section class="modal profile-panel" role="dialog" aria-modal="true" aria-labelledby="profilePanelTitle"><header class="profile-panel-head"><span class="notification-type-icon">${icon('user')}</span><div><h2 id="profilePanelTitle">Profile Control Center</h2><p>Role-aware account management</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close profile">${icon('x')}</button></header><div class="profile-identity">${profilePhoto(account)}<div class="profile-identity-copy"><h3>${safe(account.name)}</h3><p>${safe(titleCase(account.role))} · ${safe(organization)}</p><span class="profile-rating">★ ${profilePayload.rating||'New'} · ${profilePayload.reviewCount||0} reviews</span> <span class="status-pill">${safe(titleCase(account.status))}</span></div><button class="button secondary" data-profile-tab="edit" type="button">${icon('pencil')} Edit Profile</button></div><nav class="profile-panel-tabs" aria-label="Profile sections">${tabs.map(([id,label])=>`<button class="${profileTab===id?'active':''}" data-profile-tab="${id}" type="button">${safe(label)}</button>`).join('')}</nav><div id="profilePanelBody" class="profile-panel-body">${renderProfileTab()}</div><footer class="profile-panel-actions"><button class="button secondary" data-action="profile-logout" type="button">${icon('logout')} Logout</button><span style="margin-right:auto"></span><button class="button secondary" data-profile-tab="edit" type="button">${icon('pencil')} Edit Profile</button>${publishIdsForRole(user?.role).length?`<button class="button primary" data-action="profile-create" type="button">${icon('circle-plus')} Upload / Create</button>`:''}</footer></section></div>`;
    requestAnimationFrame(() => $(`.profile-panel-tabs [data-profile-tab="${profileTab}"]`)?.scrollIntoView({block:'nearest',inline:'center'}));
  }

  function detailCell(label,value){return `<div class="detail-cell"><span>${safe(label)}</span><strong>${safe(value||'Not added')}</strong></div>`;}
  function renderProfileTab() {
    const account=profilePayload.profile,details=account.profile||{},counts=profilePayload.counts||{};
    if(profileTab==='edit')return renderProfileEdit();
    if(profileTab==='details'){
      const roleFields=account.role==='student'?[['University',details.university],['Faculty',details.faculty],['Department / Course',details.department],['Semester / Year',details.semester],['Student ID',details.studentId],['Date of Birth',details.dateOfBirth]]:account.role==='company'?[['Company',details.companyName],['Designation',details.designation],['Industry',details.industry],['Website',details.website]]:[['Address',details.address]];
      const summary=account.role==='student'?[['Marketplace',counts.marketplace||0,'marketplace'],['Services',counts.services||0,'services'],['Rides',counts.rides||0,'rides'],['Saved',appState.saved.length,'saved'],['Reviews',profilePayload.reviewCount||0,'reviews']]:account.role==='company'?[['Internships',counts.internships||0,'internships'],['Accommodation',counts.accommodation||0,'accommodation'],['Messages',appState.conversations.length,'messages'],['Reviews',profilePayload.reviewCount||0,'reviews']]:[['Accommodation',counts.accommodation||0,'accommodation'],['Saved',appState.saved.length,'saved'],['Reviews',profilePayload.reviewCount||0,'reviews']];
      return `<div class="profile-summary-grid">${summary.map(([label,value,target])=>`<button class="summary-button" data-profile-summary="${target}" type="button"><strong>${value}</strong><span>${safe(label)}</span></button>`).join('')}</div><div class="profile-section-title"><div><h3>Account details</h3><p>Information stored securely in your TREVORA profile.</p></div></div><div class="profile-details-grid">${detailCell('Full name',account.name)}${detailCell('Role',titleCase(account.role))}${detailCell('Email',account.email)}${detailCell('Phone',account.phone)}${roleFields.map(([a,b])=>detailCell(a,b)).join('')}${detailCell('Address',details.address)}${detailCell('Joined',account.createdAt?new Date(account.createdAt).toLocaleDateString():'TREVORA member')}${detailCell('Status',titleCase(account.status))}</div><div class="panel" style="margin-top:14px"><span class="eyebrow">About</span><p>${safe(details.bio||'Add a bio to help the TREVORA community know you better.')}</p><div>${(Array.isArray(details.skills)?details.skills:[]).map(item=>`<span class="tag" style="margin:3px">${safe(item)}</span>`).join('')}</div></div>`;
    }
    if(profileTab==='content'){
      const own=serverListings.filter(item=>Number(item.is_owned)===1||Number(item.user_id)===Number(account.id));
      return `<div class="profile-section-title"><div><h3>My Content</h3><p>${own.length} database listings owned by this account.</p></div><button class="button primary compact" data-action="profile-create" type="button">${icon('circle-plus')} Create</button></div><div class="feature-list">${own.length?own.map(item=>featureRow(item)).join(''):'<div class="empty-state"><span>'+icon('circle-plus')+'</span><h3>No content yet</h3><p>Create your first role-appropriate listing.</p><button class="button primary" data-action="profile-create" type="button">Create listing</button></div>'}</div>`;
    }
    if(profileTab==='activity')return `<div class="profile-section-title"><div><h3>Recent Activity</h3><p>Database activity for your account.</p></div></div><div class="timeline">${(profilePayload.activity||[]).map(item=>`<div class="timeline-item"><span class="timeline-mark">${icon('check')}</span><div><h3>${safe(item.description)}</h3><p>${safe(titleCase(item.activity_type))}</p></div><time>${safe(relativeTime(item.created_at))}</time></div>`).join('')||'<div class="empty-state"><h3>No recent activity</h3></div>'}</div>`;
    if(profileTab==='saved'){const list=allListings().filter(item=>appState.saved.includes(String(item.id)));return `<div class="profile-section-title"><div><h3>Saved Items</h3><p>Open or remove anything you bookmarked.</p></div></div><div class="feature-list">${list.length?list.map(featureRow).join(''):'<div class="empty-state"><h3>No saved items yet</h3></div>'}</div>`;}
    if(profileTab==='reviews')return `<div class="profile-section-title"><div><h3>Reviews & Ratings</h3><p>Average rating ${profilePayload.rating||'New'} from ${profilePayload.reviewCount||0} reviews.</p></div></div>${(profilePayload.reviews||[]).map(review=>`<div class="review-card"><span class="avatar">${safe(review.reviewer_name[0])}</span><div><strong>${safe(review.reviewer_name)}</strong><div class="review-stars">${'★'.repeat(Number(review.rating))}</div><p>${safe(review.comment)}</p></div><time>${safe(relativeTime(review.created_at))}</time></div>`).join('')||'<div class="empty-state"><span>'+icon('star')+'</span><h3>No reviews yet</h3><p>Your community feedback will appear here.</p></div>'}`;
    if(profileTab==='settings')return renderProfileSettings(details);
    if(profileTab==='security')return `<div class="profile-section-title"><div><h3>Security</h3><p>Change your password using verified credentials.</p></div></div><form id="passwordForm" class="profile-form-grid"><label>Current password<input id="currentPassword" type="password" required autocomplete="current-password"></label><label>New password<input id="newPassword" type="password" required minlength="8" autocomplete="new-password"></label><label>Confirm new password<input id="confirmNewPassword" type="password" required minlength="8" autocomplete="new-password"></label><div class="full"><button class="button primary" type="submit">Change password</button></div></form><div class="security-zone"><h3>Account actions</h3><p style="color:var(--muted);font-size:.75rem">Deactivation signs you out and disables access. Account deletion is a recoverable soft-delete handled by an administrator.</p><div class="photo-editor-actions"><button class="button secondary" data-account-action="deactivate" type="button">Deactivate account</button><button class="button danger" data-account-action="delete_account" type="button">Delete account</button></div></div>`;
    return '';
  }

  function renderProfileEdit(){
    const account=profilePayload.profile,d=account.profile||{};
    const roleFields=account.role==='student'?`<label>University<input id="editUniversity" value="${safe(d.university||'')}"></label><label>Faculty<input id="editFaculty" value="${safe(d.faculty||'')}"></label><label>Department / Course<input id="editDepartment" value="${safe(d.department||'')}"></label><label>Semester / Year<input id="editSemester" value="${safe(d.semester||'')}"></label><label>Student ID<input id="editStudentId" value="${safe(d.studentId||'')}"></label><label>Date of Birth<input id="editDob" type="date" value="${safe(d.dateOfBirth||'')}"></label>`:account.role==='company'?`<label>Company name<input id="editCompanyName" value="${safe(d.companyName||'')}"></label><label>Designation<input id="editDesignation" value="${safe(d.designation||'')}"></label><label>Industry<input id="editIndustry" value="${safe(d.industry||'')}"></label><label>Website<input id="editWebsite" type="url" value="${safe(d.website||'')}"></label>`:'';
    return `<form id="profileEditForm"><div class="photo-editor">${profilePhoto(account)}<div><strong>Profile photo</strong><p style="margin:3px 0;color:var(--muted);font-size:.7rem">JPG, PNG or WebP · maximum 5 MB</p><div class="photo-editor-actions"><label class="mini-action" style="margin:0;cursor:pointer">Change photo<input id="profilePhotoInput" class="hidden" type="file" accept="image/jpeg,image/png,image/webp"></label><button class="mini-action" data-action="remove-profile-photo" type="button">Remove</button></div></div></div><div class="profile-form-grid"><label>Full name<input id="editName" required value="${safe(account.name)}"></label><label>Email<input id="editEmail" type="email" required value="${safe(account.email)}"></label><label>Phone<input id="editPhone" value="${safe(account.phone||'')}"></label>${roleFields}<label class="full">Address<input id="editAddress" value="${safe(d.address||'')}"></label><label class="full">Bio<textarea id="editBio" rows="4">${safe(d.bio||'')}</textarea></label><label class="full">Skills / interests<input id="editSkills" value="${safe((Array.isArray(d.skills)?d.skills:[]).join(', '))}"></label></div><p id="profileEditError" class="form-error"></p><div class="modal-actions"><button class="button secondary" data-profile-tab="details" type="button">Cancel</button><button class="button primary" type="submit">Save changes</button></div></form>`;
  }

  function renderProfileSettings(details){
    const notificationSettings=roleNotificationTypes().filter(([id])=>id!=='all').map(([id,label])=>`<div class="setting-row"><div><h3>${safe(label)}</h3><p>Receive ${safe(label.toLowerCase())} notifications.</p></div><label class="switch"><input data-notification-pref="${id}" type="checkbox" ${appState.notificationPrefs?.[id]!==false?'checked':''}><span></span></label></div>`).join('');
    return `<div class="profile-section-title"><div><h3>Profile Settings</h3><p>Appearance changes affect the complete TREVORA website.</p></div></div><div class="setting-row"><div><h3>Light theme</h3><p>Use a bright liquid-glass interface.</p></div><label class="switch"><input id="themeToggle" type="checkbox" ${appState.theme==='light'?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Compact density</h3><p>Show more content in less space.</p></div><label class="switch"><input id="compactToggle" type="checkbox" ${appState.compact?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Reduced motion</h3><p>Minimize interface animation.</p></div><label class="switch"><input id="motionToggle" type="checkbox" ${appState.reducedMotion?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Text size</h3><p>Choose your reading size.</p></div><select id="textSizeSelect" style="width:150px;margin:0"><option value="15" ${appState.textSize==15?'selected':''}>Small</option><option value="16" ${appState.textSize==16?'selected':''}>Default</option><option value="18" ${appState.textSize==18?'selected':''}>Large</option></select></div><div class="section-title"><h3>Notification categories</h3></div>${notificationSettings}<div class="section-title"><h3>Privacy</h3></div><div class="setting-row"><div><h3>Phone visibility</h3><p>Allow members to see your phone number.</p></div><label class="switch"><input id="phoneVisibility" type="checkbox" ${details.phoneVisible?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Email visibility</h3><p>Allow members to see your email.</p></div><label class="switch"><input id="emailVisibility" type="checkbox" ${details.emailVisible?'checked':''}><span></span></label></div>`;
  }

  function renderSettings() {
    $('#mainContent').innerHTML = `${pageHead('Settings','Make TREVORA feel right for you.')}<section class="settings-layout"><aside class="panel settings-menu"><button class="active" type="button">Appearance</button><button data-nav="profile" type="button">Profile</button><button data-nav="notifications" type="button">Notifications</button><button data-nav="support" type="button">Safety & support</button></aside><div class="panel"><span class="eyebrow">Appearance</span><div class="setting-row"><div><h3>Light theme</h3><p>Use a bright, high-contrast interface.</p></div><label class="switch"><input id="themeToggle" type="checkbox" ${appState.theme==='light'?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Compact cards</h3><p>Show more information in less vertical space.</p></div><label class="switch"><input id="compactToggle" type="checkbox" ${appState.compact?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Reduce motion</h3><p>Disable interface animation and smooth movement.</p></div><label class="switch"><input id="motionToggle" type="checkbox" ${appState.reducedMotion?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Text size</h3><p>Choose the most comfortable reading size.</p></div><select id="textSizeSelect" style="width:150px;margin:0"><option value="15" ${appState.textSize==15?'selected':''}>Small</option><option value="16" ${appState.textSize==16?'selected':''}>Default</option><option value="18" ${appState.textSize==18?'selected':''}>Large</option></select></div><div class="setting-row"><div><h3>Session</h3><p>Sign out safely from this browser.</p></div><button class="button danger" data-action="logout" type="button">Sign out</button></div></div></section>`;
  }

  function renderSupport() {
    $('#mainContent').innerHTML = `${pageHead('Help & Support','Tell us what you need. We will keep a reference for every request.')}<section class="two-column"><form id="supportForm" class="panel"><span class="eyebrow">Contact support</span><h2 style="margin:8px 0 20px">How can we help?</h2><label>Request type<select id="supportType"><option>General question</option><option>Safety concern</option><option>Account access</option><option>Report a listing</option><option>Technical issue</option></select></label><label>Subject<input id="supportSubject" required placeholder="A short summary"></label><label>Message<textarea id="supportMessage" rows="6" required placeholder="Include the details we should know"></textarea></label><button class="button primary wide" type="submit">Submit support request</button></form><aside class="panel"><span class="eyebrow">Quick help</span><h2 style="margin:8px 0">Safety comes first.</h2><p style="color:var(--muted)">Meet marketplace members in public campus locations, verify accommodation before paying, and never share passwords or one-time codes.</p><div class="feature-list"><div class="feature-row"><span class="stat-icon">✓</span><div><h3>Verify profiles</h3><p>Check identity and context before making plans.</p></div></div><div class="feature-row"><span class="stat-icon">⚑</span><div><h3>Report concerns</h3><p>Use this form and select Safety concern.</p></div></div><div class="feature-row"><span class="stat-icon">☎</span><div><h3>Emergency</h3><p>Contact local emergency or university security services.</p></div></div></div></aside></section>`;
  }

  function renderAbout() {
    $('#mainContent').innerHTML = `${pageHead('About TREVORA','A student-first ecosystem designed around real campus life.')}<section class="hero" style="background-image:linear-gradient(90deg,rgba(2,25,47,.96),rgba(2,25,47,.32)),url('assets/images/campus.jpg')"><div class="hero-content"><span class="eyebrow">Our purpose</span><h1>Opportunity belongs within reach.</h1><p>TREVORA brings trusted discovery, exchange, support, mobility, community, and career growth into one thoughtfully connected university platform.</p></div></section><div class="section-title"><h2>What we believe</h2></div><section class="quick-grid"><div class="quick-card"><span class="q-icon">✓</span><h3>Trust by design</h3><p>Clear roles, secure accounts, and responsible community tools.</p></div><div class="quick-card"><span class="q-icon">♧</span><h3>Built for belonging</h3><p>A useful place for every university community member.</p></div><div class="quick-card"><span class="q-icon">↗</span><h3>Real momentum</h3><p>Practical paths from campus needs to future opportunity.</p></div><div class="quick-card"><span class="q-icon">◈</span><h3>One ecosystem</h3><p>Connected experiences instead of disconnected portals.</p></div></section>`;
  }

  const adminDate = value => value ? new Date(String(value).replace(' ','T')).toLocaleString(undefined,{dateStyle:'medium',timeStyle:'short'}) : 'Not recorded';
  const adminStatus = value => `<span class="admin-status status-${safe(String(value||'unknown').replace('_','-'))}">${safe(titleCase(value||'Unknown'))}</span>`;
  const adminLoading = (title,subtitle) => { $('#mainContent').innerHTML=`${pageHead(title,subtitle)}<section class="admin-loading-grid"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></section><section class="panel admin-loading-panel"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></section>`; };
  const adminEmpty = (title,copy) => `<div class="admin-empty">${icon('check')}<h3>${safe(title)}</h3><p>${safe(copy)}</p></div>`;
  const adminQuick = (id,iconName,title,copy,count='') => `<button class="admin-quick-card" data-nav="${id}" type="button"><span class="admin-quick-icon">${icon(iconName)}</span><span><strong>${safe(title)}</strong><small>${safe(copy)}</small></span>${count!==''?`<b>${safe(count)}</b>`:''}</button>`;
  const adminFilterQuick = (attribute,value,iconName,title,count,active=false) => `<button class="admin-quick-card compact ${active?'active':''}" ${attribute}="${safe(value)}" type="button"><span class="admin-quick-icon">${icon(iconName)}</span><span><strong>${safe(title)}</strong><small>${safe(count)} records</small></span></button>`;
  const maxValue = rows => Math.max(1,...rows.map(row=>Number(row.total)||0));

  async function renderAdmin() {
    adminLoading('Admin Dashboard','Your secure platform control center.');
    try {
      const data=await request(`${endpoints.admin}?view=dashboard`);adminCache.dashboard=data;
      const s=data.stats||{};
      const stats=[['admin-users','users','Total Users',s.total_users||0],['admin-users','graduation-cap','Students',s.students||0],['admin-users','briefcase','Companies',s.companies||0],['admin-users','globe','Public Users',s.public_users||0],['admin-content','layers','All Content',s.total_content||0],['admin-content','shopping-bag','Marketplace',s.marketplace||0],['admin-content','briefcase','Internships',s.internships||0],['admin-reports','flag','Open Reports',s.reports||0],['admin-support','lifebuoy','Open Tickets',s.tickets||0]];
      const growthMax=maxValue(data.growth||[]),moduleMax=maxValue(data.modules||[]);
      const recentUsers=(data.recentUsers||[]).map(row=>`<tr><td><button class="admin-link" data-admin-user="${row.id}" type="button">${safe(row.full_name)}</button><small>${safe(row.email)}</small></td><td>${adminStatus(row.role)}</td><td>${adminStatus(row.status)}</td><td>${safe(relativeTime(row.created_at))}</td></tr>`).join('');
      const recentContent=(data.recentContent||[]).map(row=>`<tr><td><button class="admin-link" data-admin-content="${row.id}" type="button">${safe(row.title)}</button><small>${safe(row.owner)}</small></td><td>${safe(modules[row.module]?.title||titleCase(row.module))}</td><td>${adminStatus(row.status)}</td><td>${safe(relativeTime(row.created_at))}</td></tr>`).join('');
      $('#mainContent').innerHTML=`${pageHead('Admin Dashboard',`Good to see you, ${user?.name||'Administrator'}. Here is the live platform overview.`, '<button class="button primary" data-nav="admin-notices" type="button">'+icon('bell-ring')+' Create notice</button>')}
        <section class="admin-overview-grid">${stats.map(([nav,ic,label,value])=>`<button class="admin-stat-card" data-nav="${nav}" type="button"><span>${icon(ic)}</span><div><strong>${safe(value)}</strong><small>${safe(label)}</small></div><b>View →</b></button>`).join('')}</section>
        <div class="section-title"><h2>Quick management</h2><p>Open a complete management workspace</p></div>
        <section class="admin-quick-grid">${adminQuick('admin-users','users','Manage Users','Accounts, roles and access')}${adminQuick('admin-content','layers','Manage Content','Moderate every module')}${adminQuick('admin-notices','bell-ring','Opening Notices','Create, schedule and pin')}${adminQuick('announcements','megaphone','Announcements','Send targeted updates')}${adminQuick('admin-reports','flag','Reports & Safety','Review safety cases')}${adminQuick('admin-support','lifebuoy','Support Tickets','Reply and resolve')}${adminQuick('admin-analytics','chart','Analytics','Growth and engagement')}${adminQuick('admin-settings','settings','System Settings','Platform configuration')}</section>
        <section class="admin-chart-grid"><article class="panel admin-chart"><header><div><span class="eyebrow">USER GROWTH</span><h2>Last 7 days</h2></div><span class="status-pill">Database live</span></header><div class="bar-chart">${(data.growth||[]).length?(data.growth||[]).map(row=>`<div><span style="height:${Math.max(8,Math.round(Number(row.total)/growthMax*100))}%"></span><b>${safe(row.total)}</b><small>${safe(new Date(row.day).toLocaleDateString(undefined,{weekday:'short'}))}</small></div>`).join(''):'<p>No registrations in this period.</p>'}</div></article><article class="panel admin-chart"><header><div><span class="eyebrow">CONTENT ACTIVITY</span><h2>Live modules</h2></div></header><div class="horizontal-bars">${(data.modules||[]).length?(data.modules||[]).map(row=>`<div><label><span>${safe(modules[row.module]?.title||titleCase(row.module))}</span><b>${safe(row.total)}</b></label><i><span style="width:${Math.max(4,Math.round(Number(row.total)/moduleMax*100))}%"></span></i></div>`).join(''):'<p>No database content yet.</p>'}</div></article></section>
        <section class="admin-recent-grid"><article class="panel admin-table-card"><header><div><span class="eyebrow">RECENT REGISTRATIONS</span><h2>New users</h2></div><button class="mini-action" data-nav="admin-users" type="button">View all →</button></header><div class="admin-table-scroll"><table class="data-table"><thead><tr><th>User</th><th>Role</th><th>Status</th><th>Joined</th></tr></thead><tbody>${recentUsers||`<tr><td colspan="4">No registrations yet.</td></tr>`}</tbody></table></div></article><article class="panel admin-table-card"><header><div><span class="eyebrow">RECENT CONTENT</span><h2>Latest posts</h2></div><button class="mini-action" data-nav="admin-content" type="button">View all →</button></header><div class="admin-table-scroll"><table class="data-table"><thead><tr><th>Content</th><th>Module</th><th>Status</th><th>Posted</th></tr></thead><tbody>${recentContent||`<tr><td colspan="4">No content yet.</td></tr>`}</tbody></table></div></article></section>
        <section class="admin-activity-strip">${adminQuick('admin-reports','flag','Recent Reports','Safety cases requiring review',(data.recentReports||[]).length)}${adminQuick('admin-support','lifebuoy','Recent Support','Customer requests',(data.recentTickets||[]).length)}${adminQuick('admin-audit','scroll','Admin Activity','Immutable action history',(data.recentAudit||[]).length)}</section>`;
    }catch(error){$('#mainContent').innerHTML=`${pageHead('Admin Dashboard','Secure control center')}<section class="panel">${adminEmpty('Dashboard unavailable',error.message)}</section>`;}
  }

  async function renderAdminUsers(){
    adminLoading('User Management','Search, inspect and manage account access.');
    try{const params=new URLSearchParams({view:'users',...adminFilters});const data=await request(`${endpoints.admin}?${params}`);adminCache.users=data.users||[];
      const counts={all:data.count||0,student:adminCache.users.filter(x=>x.role==='student').length,company:adminCache.users.filter(x=>x.role==='company').length,public:adminCache.users.filter(x=>x.role==='public').length,active:adminCache.users.filter(x=>x.status==='active').length,suspended:adminCache.users.filter(x=>x.status==='suspended').length,blocked:adminCache.users.filter(x=>x.status==='blocked').length};
      const rows=adminCache.users.map(row=>{const org=row.profile?.university||row.profile?.companyName||'Not provided';return `<tr><td><span class="admin-user-cell"><span class="avatar">${safe(row.full_name.charAt(0))}</span><span><button class="admin-link" data-admin-user="${row.id}" type="button">${safe(row.full_name)}</button><small>#${row.id} · ${safe(row.email)}</small></span></span></td><td>${adminStatus(row.role)}</td><td>${safe(org)}</td><td>${adminStatus(row.status)}</td><td>${safe(adminDate(row.created_at))}</td><td>${safe(row.last_active?relativeTime(row.last_active):'Never')}</td><td><div class="admin-row-actions"><button class="mini-action" data-admin-user="${row.id}" type="button">${icon('eye')} View</button><button class="mini-action" data-admin-confirm="user_status" data-id="${row.id}" data-status="${row.status==='active'?'suspended':'active'}" data-title="${row.status==='active'?'Suspend':'Reactivate'} ${safe(row.full_name)}" type="button">${row.status==='active'?'Suspend':'Reactivate'}</button></div></td></tr>`}).join('');
      $('#mainContent').innerHTML=`${pageHead('User Management','Role-aware account control with protected moderation actions.')}<section class="admin-filter-cards">${adminFilterQuick('data-admin-role','all','users','All Users',counts.all,adminFilters.role==='all')}${adminFilterQuick('data-admin-role','student','graduation-cap','Students',counts.student,adminFilters.role==='student')}${adminFilterQuick('data-admin-role','company','briefcase','Companies',counts.company,adminFilters.role==='company')}${adminFilterQuick('data-admin-role','public','globe','Public Users',counts.public,adminFilters.role==='public')}${adminFilterQuick('data-admin-status','active','check','Active',counts.active,adminFilters.status==='active')}${adminFilterQuick('data-admin-status','suspended','flag','Suspended',counts.suspended,adminFilters.status==='suspended')}${adminFilterQuick('data-admin-status','blocked','shield','Blocked',counts.blocked,adminFilters.status==='blocked')}</section><section class="panel admin-data-panel"><div class="admin-toolbar"><input id="adminSearch" type="search" value="${safe(adminFilters.q)}" placeholder="Search name, email or user ID…"><select id="adminRoleFilter"><option value="all">All roles</option><option value="student" ${adminFilters.role==='student'?'selected':''}>Students</option><option value="company" ${adminFilters.role==='company'?'selected':''}>Companies</option><option value="public" ${adminFilters.role==='public'?'selected':''}>Public</option></select><select id="adminStatusFilter"><option value="all">All status</option>${['active','suspended','blocked','deactivated','pending'].map(x=>`<option value="${x}" ${adminFilters.status===x?'selected':''}>${titleCase(x)}</option>`).join('')}</select><select id="adminSort"><option value="newest" ${adminFilters.sort==='newest'?'selected':''}>Newest</option><option value="oldest" ${adminFilters.sort==='oldest'?'selected':''}>Oldest</option><option value="name" ${adminFilters.sort==='name'?'selected':''}>Name A–Z</option></select></div><div class="admin-result-count"><strong>${data.count||0}</strong> users found</div><div class="admin-table-scroll"><table class="data-table admin-data-table"><thead><tr><th>User</th><th>Role</th><th>University / Company</th><th>Status</th><th>Registered</th><th>Last Active</th><th>Actions</th></tr></thead><tbody>${rows||`<tr><td colspan="7">${adminEmpty('No matching users','Change the search or filters and try again.')}</td></tr>`}</tbody></table></div></section>`;
    }catch(error){toast(error.message,'error');}
  }

  async function renderAdminContent(){
    adminLoading('Content Management','Monitor user-generated content after automatic publishing.');
    try{const params=new URLSearchParams({view:'content',q:adminFilters.q,module:adminFilters.module,status:adminFilters.status,sort:adminFilters.sort});const data=await request(`${endpoints.admin}?${params}`);adminCache.content=data.content||[];const moduleCounts=Object.fromEntries(Object.keys(modules).map(id=>[id,adminCache.content.filter(x=>x.module===id).length]));
      const rows=adminCache.content.map(row=>`<tr><td><span class="admin-content-cell">${row.image?`<img src="${safe(row.image)}" alt="" onerror="this.remove()">`:`<span>${icon(modules[row.module]?.icon||'layers')}</span>`}<span><button class="admin-link" data-admin-content="${row.id}" type="button">${safe(row.title)}</button><small>#${row.id} · ${safe(row.owner)}</small></span></span></td><td>${safe(modules[row.module]?.title||titleCase(row.module))}<small>${safe(row.category)}</small></td><td>${safe(row.price||'Contact')}</td><td>${adminStatus(row.status)}</td><td><span class="report-count ${Number(row.report_count)>0?'has-reports':''}">${safe(row.report_count)} reports</span></td><td>${safe(relativeTime(row.created_at))}</td><td><div class="admin-row-actions"><button class="mini-action" data-admin-content="${row.id}" type="button">View</button><button class="mini-action" data-admin-confirm="listing_status" data-id="${row.id}" data-status="${row.status==='hidden'?'active':'hidden'}" data-title="${row.status==='hidden'?'Restore':'Hide'} content" type="button">${row.status==='hidden'?'Restore':'Hide'}</button></div></td></tr>`).join('');
      $('#mainContent').innerHTML=`${pageHead('Content Management','Users publish after validation; administrators monitor safety and quality.')}<section class="admin-filter-cards">${adminFilterQuick('data-admin-module','all','layers','All Content',data.count||0,adminFilters.module==='all')}${Object.keys(modules).map(id=>adminFilterQuick('data-admin-module',id,modules[id].icon,modules[id].title,moduleCounts[id]||0,adminFilters.module===id)).join('')}</section><section class="panel admin-data-panel"><div class="admin-toolbar"><input id="adminSearch" type="search" value="${safe(adminFilters.q)}" placeholder="Search title, category or owner…"><select id="adminModuleFilter"><option value="all">All modules</option>${Object.keys(modules).map(id=>`<option value="${id}" ${adminFilters.module===id?'selected':''}>${safe(modules[id].title)}</option>`).join('')}</select><select id="adminStatusFilter"><option value="all">All status</option>${['active','hidden','sold','closed'].map(x=>`<option value="${x}" ${adminFilters.status===x?'selected':''}>${titleCase(x)}</option>`).join('')}</select><select id="adminSort"><option value="newest" ${adminFilters.sort==='newest'?'selected':''}>Newest</option><option value="oldest" ${adminFilters.sort==='oldest'?'selected':''}>Oldest</option><option value="title" ${adminFilters.sort==='title'?'selected':''}>Title A–Z</option></select></div><div class="admin-result-count"><strong>${data.count||0}</strong> content records</div><div class="admin-table-scroll"><table class="data-table admin-data-table"><thead><tr><th>Content</th><th>Module / Category</th><th>Price</th><th>Status</th><th>Reports</th><th>Posted</th><th>Actions</th></tr></thead><tbody>${rows||`<tr><td colspan="7">${adminEmpty('No matching content','Change the selected filters and try again.')}</td></tr>`}</tbody></table></div></section>`;
    }catch(error){toast(error.message,'error');}
  }

  async function renderAdminNotices(){
    adminLoading('Opening Notices','Create, schedule, preview and manage opening notices.');
    try{const data=await request(`${endpoints.admin}?view=notices`);adminCache.notices=data.notices||[];const tests={all:()=>true,active:x=>Number(x.is_active)===1,inactive:x=>Number(x.is_active)!==1,pinned:x=>Number(x.is_pinned)===1,scheduled:x=>new Date(x.published_at)>new Date(),expired:x=>x.expires_at&&new Date(x.expires_at)<new Date()};const counts=Object.fromEntries(Object.keys(tests).map(key=>[key,adminCache.notices.filter(tests[key]).length]));const visible=adminCache.notices.filter(tests[adminNoticeFilter]||tests.all);
      const rows=visible.map(row=>`<tr><td>#${row.id}</td><td><button class="admin-link" data-admin-notice-preview="${row.id}" type="button">${safe(row.title)}</button><small>${safe(row.notice_type)} · ${safe(row.priority)}</small></td><td>${Number(row.is_active)?adminStatus('active'):adminStatus('inactive')}</td><td>${Number(row.is_pinned)?adminStatus('pinned'):'—'}</td><td>${safe(adminDate(row.published_at))}</td><td>${safe(row.expires_at?adminDate(row.expires_at):'No expiry')}</td><td><div class="admin-row-actions"><button class="mini-action" data-admin-notice-preview="${row.id}" type="button">Preview</button><button class="mini-action" data-admin-notice-edit="${row.id}" type="button">Edit</button><button class="mini-action" data-admin-notice-state="${Number(row.is_active)?'deactivate':'activate'}" data-id="${row.id}" type="button">${Number(row.is_active)?'Deactivate':'Activate'}</button><button class="mini-action" data-admin-notice-state="${Number(row.is_pinned)?'unpin':'pin'}" data-id="${row.id}" type="button">${Number(row.is_pinned)?'Unpin':'Pin'}</button><button class="mini-action danger-text" data-admin-confirm="notice_delete" data-id="${row.id}" data-title="Delete notice" type="button">Delete</button></div></td></tr>`).join('');
      $('#mainContent').innerHTML=`${pageHead('Opening Notices','Control the notice members see before entering TREVORA.','<button class="button primary" data-admin-notice-new type="button">'+icon('circle-plus')+' Create notice</button>')}<section class="admin-filter-cards">${adminFilterQuick('data-admin-notice-filter','all','bell-ring','All Notices',counts.all,adminNoticeFilter==='all')}${adminFilterQuick('data-admin-notice-filter','active','check','Active',counts.active,adminNoticeFilter==='active')}${adminFilterQuick('data-admin-notice-filter','inactive','flag','Inactive',counts.inactive,adminNoticeFilter==='inactive')}${adminFilterQuick('data-admin-notice-filter','pinned','pin','Pinned',counts.pinned,adminNoticeFilter==='pinned')}${adminFilterQuick('data-admin-notice-filter','scheduled','calendar','Scheduled',counts.scheduled,adminNoticeFilter==='scheduled')}${adminFilterQuick('data-admin-notice-filter','expired','scroll','Expired',counts.expired,adminNoticeFilter==='expired')}</section><section class="panel admin-data-panel"><div class="admin-result-count"><strong>${visible.length}</strong> notices</div><div class="admin-table-scroll"><table class="data-table admin-data-table"><thead><tr><th>ID</th><th>Notice</th><th>Status</th><th>Pinned</th><th>Publish</th><th>Expiry</th><th>Actions</th></tr></thead><tbody>${rows||`<tr><td colspan="7">${adminEmpty('No notices found','Choose another notice filter or create a new notice.')}</td></tr>`}</tbody></table></div></section>`;
    }catch(error){toast(error.message,'error');}
  }

  async function renderAdminReports(){
    adminLoading('Reports & Safety','Review community reports and record moderation outcomes.');
    try{const params=new URLSearchParams({view:'reports',q:adminFilters.q,status:adminFilters.status});const data=await request(`${endpoints.admin}?${params}`);adminCache.reports=data.reports||[];const counts=Object.fromEntries(['submitted','under_review','resolved','rejected'].map(s=>[s,adminCache.reports.filter(x=>x.status===s).length]));const rows=adminCache.reports.map(row=>`<tr><td>#${row.id}</td><td><button class="admin-link" data-admin-report="${row.id}" type="button">${safe(row.reason)}</button><small>${safe(row.target_type)} · ${safe(row.reporter)}</small></td><td>${adminStatus(row.priority)}</td><td>${adminStatus(row.status)}</td><td>${safe(adminDate(row.created_at))}</td><td><div class="admin-row-actions"><button class="mini-action" data-admin-report="${row.id}" type="button">View</button>${row.status==='submitted'?`<button class="mini-action" data-admin-confirm="report_status" data-id="${row.id}" data-status="under_review" data-title="Mark report under review" type="button">Review</button>`:''}${!['resolved','rejected'].includes(row.status)?`<button class="mini-action" data-admin-confirm="report_status" data-id="${row.id}" data-status="resolved" data-title="Resolve report" type="button">Resolve</button>`:''}</div></td></tr>`).join('');$('#mainContent').innerHTML=`${pageHead('Reports & Safety','Every moderation outcome is protected and audit logged.')}<section class="admin-filter-cards">${adminFilterQuick('data-admin-status','all','flag','All Reports',adminCache.reports.length,adminFilters.status==='all')}${adminFilterQuick('data-admin-status','submitted','bell-ring','Submitted',counts.submitted||0,adminFilters.status==='submitted')}${adminFilterQuick('data-admin-status','under_review','eye','Under Review',counts.under_review||0,adminFilters.status==='under_review')}${adminFilterQuick('data-admin-status','resolved','check','Resolved',counts.resolved||0,adminFilters.status==='resolved')}${adminFilterQuick('data-admin-status','rejected','x','Rejected',counts.rejected||0,adminFilters.status==='rejected')}</section><section class="panel admin-data-panel"><div class="admin-toolbar"><input id="adminSearch" type="search" value="${safe(adminFilters.q)}" placeholder="Search reports…"><select id="adminStatusFilter"><option value="all">All status</option>${['submitted','under_review','resolved','rejected'].map(x=>`<option value="${x}" ${adminFilters.status===x?'selected':''}>${titleCase(x)}</option>`).join('')}</select></div><div class="admin-table-scroll"><table class="data-table admin-data-table"><thead><tr><th>ID</th><th>Report</th><th>Priority</th><th>Status</th><th>Submitted</th><th>Actions</th></tr></thead><tbody>${rows||`<tr><td colspan="6">${adminEmpty('No reports found','The selected safety queue is clear.')}</td></tr>`}</tbody></table></div></section>`;}catch(error){toast(error.message,'error');}
  }

  async function renderAdminSupport(){
    adminLoading('Support Tickets','Respond, prioritize and resolve member requests.');
    try{const params=new URLSearchParams({view:'support',q:adminFilters.q,status:adminFilters.status});const data=await request(`${endpoints.admin}?${params}`);adminCache.tickets=data.tickets||[];const counts=Object.fromEntries(['open','in_progress','resolved','closed'].map(s=>[s,adminCache.tickets.filter(x=>x.status===s).length]));const rows=adminCache.tickets.map(row=>`<tr><td><button class="admin-link" data-admin-ticket="${row.id}" type="button">${safe(row.reference_code)}</button></td><td>${safe(row.user_name)}<small>${safe(titleCase(row.role))}</small></td><td>${safe(row.subject)}<small>${safe(row.ticket_type)}</small></td><td>${adminStatus(row.priority)}</td><td>${adminStatus(row.status)}</td><td>${safe(adminDate(row.created_at))}</td><td><button class="mini-action" data-admin-ticket="${row.id}" type="button">Open ticket</button></td></tr>`).join('');$('#mainContent').innerHTML=`${pageHead('Support Tickets','Manage member requests with clear status and response history.')}<section class="admin-filter-cards">${adminFilterQuick('data-admin-status','all','lifebuoy','All Tickets',adminCache.tickets.length,adminFilters.status==='all')}${adminFilterQuick('data-admin-status','open','bell','Open',counts.open||0,adminFilters.status==='open')}${adminFilterQuick('data-admin-status','in_progress','eye','In Progress',counts.in_progress||0,adminFilters.status==='in_progress')}${adminFilterQuick('data-admin-status','resolved','check','Resolved',counts.resolved||0,adminFilters.status==='resolved')}${adminFilterQuick('data-admin-status','closed','x','Closed',counts.closed||0,adminFilters.status==='closed')}</section><section class="panel admin-data-panel"><div class="admin-toolbar"><input id="adminSearch" type="search" value="${safe(adminFilters.q)}" placeholder="Search reference, subject or user…"><select id="adminStatusFilter"><option value="all">All status</option>${['open','in_progress','resolved','closed'].map(x=>`<option value="${x}" ${adminFilters.status===x?'selected':''}>${titleCase(x)}</option>`).join('')}</select></div><div class="admin-table-scroll"><table class="data-table admin-data-table"><thead><tr><th>Reference</th><th>User</th><th>Subject</th><th>Priority</th><th>Status</th><th>Created</th><th>Action</th></tr></thead><tbody>${rows||`<tr><td colspan="7">${adminEmpty('No support tickets','The selected support queue is clear.')}</td></tr>`}</tbody></table></div></section>`;}catch(error){toast(error.message,'error');}
  }

  async function renderAdminAnalytics(){
    adminLoading('Analytics','Platform growth, content, engagement and safety intelligence.');
    try{const data=await request(`${endpoints.admin}?view=analytics`);adminCache.analytics=data;const roleMax=maxValue(data.roles||[]),contentMax=maxValue(data.content||[]),safetyMax=maxValue(data.safety||[]);const chart=(title,subtitle,rows,max,label)=>`<article class="panel admin-chart"><header><div><span class="eyebrow">${safe(title)}</span><h2>${safe(subtitle)}</h2></div><span class="status-pill">Live</span></header><div class="horizontal-bars">${rows.length?rows.map(row=>`<div><label><span>${safe(titleCase(row[label]))}</span><b>${safe(row.total)}</b></label><i><span style="width:${Math.max(4,Math.round(Number(row.total)/max*100))}%"></span></i></div>`).join(''):'<p>No records yet.</p>'}</div></article>`;$('#mainContent').innerHTML=`${pageHead('Analytics','Database-driven insight across users, content and safety.')}<section class="admin-analytics-grid">${chart('USER ANALYTICS','Role distribution',data.roles||[],roleMax,'role')}${chart('CONTENT ANALYTICS','Posts by module',data.content||[],contentMax,'module')}${chart('SAFETY','Report outcomes',data.safety||[],safetyMax,'status')}<article class="panel admin-chart admin-growth-wide"><header><div><span class="eyebrow">USER GROWTH</span><h2>Last 30 days</h2></div></header><div class="bar-chart wide">${(data.growth||[]).map(row=>`<div><span style="height:${Math.max(8,Math.round(Number(row.total)/maxValue(data.growth||[])*100))}%"></span><b>${safe(row.total)}</b><small>${safe(new Date(row.day).toLocaleDateString(undefined,{month:'short',day:'numeric'}))}</small></div>`).join('')||'<p>No new registrations.</p>'}</div></article></section>`;}catch(error){toast(error.message,'error');}
  }

  async function renderAdminAudit(){adminLoading('Audit Logs','Immutable history of important administrator actions.');try{const data=await request(`${endpoints.admin}?view=audit`);adminCache.audit=data.logs||[];const rows=adminCache.audit.map(row=>`<tr><td>#${row.id}</td><td>${safe(row.admin_name)}</td><td><strong>${safe(row.action)}</strong><small>${safe(row.reason||'No reason required')}</small></td><td>${safe(row.target_type||'Platform')} ${row.target_id?`#${safe(row.target_id)}`:''}</td><td>${safe(adminDate(row.created_at))}</td></tr>`).join('');$('#mainContent').innerHTML=`${pageHead('Audit Logs','Protected, read-only administrator action history.')}<section class="panel admin-data-panel"><div class="admin-result-count"><strong>${adminCache.audit.length}</strong> recorded admin actions</div><div class="admin-table-scroll"><table class="data-table admin-data-table"><thead><tr><th>Log ID</th><th>Administrator</th><th>Action / Reason</th><th>Target</th><th>Timestamp</th></tr></thead><tbody>${rows||`<tr><td colspan="5">${adminEmpty('No audit actions yet','Important administrator actions will appear here.')}</td></tr>`}</tbody></table></div></section>`;}catch(error){toast(error.message,'error');}}

  async function renderAdminSettings(){adminLoading('System Settings','Manage safe platform configuration.');try{const data=await request(`${endpoints.admin}?view=settings`);const s=data.settings||{};adminCache.settings=s;$('#mainContent').innerHTML=`${pageHead('System Settings','Changes are saved to MySQL and recorded in the audit log.')}<section class="admin-settings-grid"><form id="adminGeneralSettings" class="panel"><span class="eyebrow">GENERAL</span><h2>Platform identity</h2><label>Website name<input id="settingWebsiteName" value="${safe(s.website_name)}" required></label><label>Tagline<input id="settingTagline" value="${safe(s.tagline)}" required></label><label>Contact email<input id="settingContactEmail" type="email" value="${safe(s.contact_email)}" required></label><button class="button primary" type="submit">Save general settings</button></form><article class="panel"><span class="eyebrow">SYSTEM</span><h2>Platform controls</h2><div class="setting-row"><div><h3>Maintenance mode</h3><p>Normal members see a professional maintenance screen. Admin access remains available.</p></div><label class="switch"><input id="maintenanceMode" type="checkbox" ${s.maintenance_mode==='1'?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Opening notices</h3><p>Show active opening notices to members.</p></div><label class="switch"><input id="openingNoticesEnabled" type="checkbox" ${s.opening_notices_enabled==='1'?'checked':''}><span></span></label></div><div class="setting-row"><div><h3>Announcements</h3><p>Allow administrator announcement broadcasting.</p></div><label class="switch"><input id="announcementsEnabled" type="checkbox" ${s.announcements_enabled==='1'?'checked':''}><span></span></label></div><label>Upload limit (MB)<select id="settingUploadLimit"><option value="2" ${s.upload_limit_mb==='2'?'selected':''}>2 MB</option><option value="5" ${s.upload_limit_mb==='5'?'selected':''}>5 MB</option><option value="10" ${s.upload_limit_mb==='10'?'selected':''}>10 MB</option></select></label></article><article class="panel admin-master-data"><span class="eyebrow">ACADEMIC MASTER DATA</span><h2>Structured university information</h2><p>University → Faculty → Department → Semester → Subject relationships are reserved for the next database data-entry phase. Existing profile information remains available and protected.</p><div class="admin-master-path"><span>Universities</span><b>→</b><span>Faculties</span><b>→</b><span>Departments</span><b>→</b><span>Semesters</span><b>→</b><span>Subjects</span></div></article></section>`;}catch(error){toast(error.message,'error');}}

  async function openAdminUser(id){
    $('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop"><section class="modal admin-view-panel"><header class="admin-panel-head"><div><span class="eyebrow">USER DETAILS</span><h2>Loading secure account…</h2></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close user details">${icon('x')}</button></header><div class="admin-panel-body profile-skeleton"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div></section></div>`;
    try{const data=await request(`${endpoints.admin}?view=user&id=${encodeURIComponent(id)}`),account=data.user,accountName=account.full_name||account.name||'TREVORA Member',p=account.profile||{};const details=[['User ID',`#${account.id}`],['Role',titleCase(account.role)],['Email',account.email],['Phone',account.phone||'Not provided'],['University / Company',p.university||p.companyName||'Not provided'],['Faculty / Industry',p.faculty||p.industry||'Not provided'],['Course / Designation',p.department||p.designation||'Not provided'],['Joined',adminDate(account.created_at)],['Last Active',account.last_active?adminDate(account.last_active):'Never'],['Status',titleCase(account.status)]];const content=(data.content||[]).map(row=>`<div class="admin-mini-record"><span>${icon(modules[row.module]?.icon||'layers')}</span><div><strong>${safe(row.title)}</strong><small>${safe(modules[row.module]?.title||titleCase(row.module))} · ${safe(row.status)}</small></div></div>`).join('');const activity=(data.activity||[]).map(row=>`<div class="admin-timeline-row"><span>${icon('scroll')}</span><div><strong>${safe(row.description)}</strong><small>${safe(adminDate(row.created_at))}</small></div></div>`).join('');
      $('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><section class="modal admin-view-panel" role="dialog" aria-modal="true" aria-labelledby="adminUserTitle"><header class="admin-panel-head"><div class="admin-panel-identity"><span class="avatar">${safe(accountName.charAt(0))}</span><div><span class="eyebrow">USER DETAILS</span><h2 id="adminUserTitle">${safe(accountName)}</h2><p>${safe(titleCase(account.role))} · ${adminStatus(account.status)}</p></div></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close user details">${icon('x')}</button></header><div class="admin-panel-body"><section class="admin-detail-grid">${details.map(([label,value])=>`<div><span>${safe(label)}</span><strong>${safe(value)}</strong></div>`).join('')}</section><section class="admin-panel-section"><header><div><span class="eyebrow">USER CONTENT</span><h3>Published records</h3></div><b>${(data.content||[]).length}</b></header><div class="admin-record-grid">${content||adminEmpty('No content yet','This user has no active database content.')}</div></section><section class="admin-panel-section"><header><div><span class="eyebrow">RECENT ACTIVITY</span><h3>Account timeline</h3></div></header><div class="admin-timeline">${activity||adminEmpty('No activity yet','Account events will appear here.')}</div></section></div><footer class="admin-panel-actions"><button class="button secondary" data-action="close-modal" type="button">Close</button><span></span>${account.status==='active'?`<button class="button secondary" data-admin-confirm="user_status" data-id="${account.id}" data-status="suspended" data-title="Suspend ${safe(accountName)}" type="button">Suspend</button><button class="button danger" data-admin-confirm="user_status" data-id="${account.id}" data-status="blocked" data-title="Block ${safe(accountName)}" type="button">Block</button>`:`<button class="button primary" data-admin-confirm="user_status" data-id="${account.id}" data-status="active" data-title="Reactivate ${safe(accountName)}" type="button">Reactivate</button>`}</footer></section></div>`;
    }catch(error){closeModal();toast(error.message,'error');}
  }

  function openAdminContent(id){
    const item=(adminCache.content||[]).find(row=>String(row.id)===String(id));if(!item)return toast('Content details are no longer available.','error');
    $('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><section class="modal admin-view-panel" role="dialog" aria-modal="true" aria-labelledby="adminContentTitle"><header class="admin-panel-head"><div><span class="eyebrow">CONTENT DETAILS</span><h2 id="adminContentTitle">${safe(item.title)}</h2><p>${safe(modules[item.module]?.title||titleCase(item.module))} · ${adminStatus(item.status)}</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close content details">${icon('x')}</button></header><div class="admin-panel-body"><div class="admin-content-detail">${item.image?`<img src="${safe(item.image)}" alt="${safe(item.title)}" onerror="this.src='${fallbackImage(item.module)}'">`:`<div class="admin-content-fallback">${icon(modules[item.module]?.icon||'layers')}</div>`}<div><span class="tag gold">${safe(item.category)}</span><h2>${safe(item.title)}</h2><p>${safe(item.description)}</p><section class="admin-detail-grid"><div><span>Owner</span><strong>${safe(item.owner)}</strong></div><div><span>Owner email</span><strong>${safe(item.owner_email)}</strong></div><div><span>Price / terms</span><strong>${safe(item.price||'Contact')}</strong></div><div><span>Location</span><strong>${safe(item.location||'Not provided')}</strong></div><div><span>Published</span><strong>${safe(adminDate(item.created_at))}</strong></div><div><span>Reports</span><strong>${safe(item.report_count)} reports</strong></div></section></div></div></div><footer class="admin-panel-actions"><button class="button secondary" data-action="close-modal" type="button">Close</button><span></span>${item.status==='hidden'?`<button class="button primary" data-admin-confirm="listing_status" data-id="${item.id}" data-status="active" data-title="Restore content" type="button">Restore</button>`:`<button class="button secondary" data-admin-confirm="listing_status" data-id="${item.id}" data-status="hidden" data-title="Hide inappropriate content" type="button">Hide</button>`}<button class="button danger" data-admin-confirm="listing_status" data-id="${item.id}" data-status="deleted" data-title="Delete content" type="button">Delete</button></footer></section></div>`;
  }

  function noticeDateInput(value){if(!value)return '';const date=new Date(String(value).replace(' ','T'));if(Number.isNaN(date.getTime()))return '';const local=new Date(date.getTime()-date.getTimezoneOffset()*60000);return local.toISOString().slice(0,16);}
  function openAdminNoticeEditor(id=0){
    const row=(adminCache.notices||[]).find(item=>Number(item.id)===Number(id))||{};
    $('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><form id="adminNoticeForm" class="modal admin-view-panel" data-id="${id}" role="dialog" aria-modal="true"><header class="admin-panel-head"><div><span class="eyebrow">OPENING NOTICE</span><h2>${id?'Edit notice':'Create notice'}</h2><p>Preview and schedule what members see before entering.</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close notice editor">${icon('x')}</button></header><div class="admin-panel-body"><div class="form-grid"><label class="full">Title<input id="adminNoticeTitle" required maxlength="220" value="${safe(row.title||'')}" placeholder="Clear notice title"></label><label>Type<select id="adminNoticeType">${['General','Important','Maintenance','Security','University Update','System Update','Emergency'].map(x=>`<option ${row.notice_type===x?'selected':''}>${x}</option>`).join('')}</select></label><label>Priority<select id="adminNoticePriority">${['Low','Normal','High','Critical'].map(x=>`<option ${row.priority===x?'selected':''}>${x}</option>`).join('')}</select></label><label>Publish date & time<input id="adminNoticePublish" type="datetime-local" value="${safe(noticeDateInput(row.published_at)||noticeDateInput(new Date()))}"></label><label>Expiry<input id="adminNoticeExpiry" type="datetime-local" value="${safe(noticeDateInput(row.expires_at))}"></label><label class="full">Message<textarea id="adminNoticeMessage" rows="9" required maxlength="5000" placeholder="Write a clear, useful notice…">${safe(row.message||'')}</textarea></label><div class="setting-row full"><div><h3>Active</h3><p>Allow the notice to appear when its schedule begins.</p></div><label class="switch"><input id="adminNoticeActive" type="checkbox" ${id?Number(row.is_active)?'checked':'':'checked'}><span></span></label></div><div class="setting-row full"><div><h3>Pin notice</h3><p>Place this notice ahead of other active notices.</p></div><label class="switch"><input id="adminNoticePinned" type="checkbox" ${Number(row.is_pinned)?'checked':''}><span></span></label></div></div><p id="adminNoticeError" class="form-error"></p></div><footer class="admin-panel-actions"><button class="button secondary" data-action="close-modal" type="button">Cancel</button><span></span><button class="button secondary" data-admin-notice-draft-preview type="button">${icon('eye')} Preview</button><button class="button primary" type="submit">${id?'Save changes':'Publish notice'}</button></footer></form></div>`;
  }

  function openAdminNoticePreview(id=0,draft=null){
    const row=draft||(adminCache.notices||[]).find(item=>Number(item.id)===Number(id));if(!row)return;
    $('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><article class="modal admin-view-panel admin-notice-preview" role="dialog" aria-modal="true"><header class="admin-panel-head"><div><span class="eyebrow">NOTICE PREVIEW · ${safe(row.type||row.notice_type||'General')}</span><h2>${safe(row.title)}</h2><p>${safe(row.priority||'Normal')} priority · ${safe(adminDate(row.publishedAt||row.published_at||new Date()))}</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close notice preview">${icon('x')}</button></header><div class="admin-panel-body"><div class="notice-preview-brand"><img src="assets/images/trevora-logo-transparent.png" alt=""><div><strong>TREVORA</strong><small>Community Notice</small></div></div><div class="notice-preview-copy">${safe(row.message).split(/\n{2,}/).map(p=>`<p>${p.replace(/\n/g,'<br>')}</p>`).join('')}</div></div><footer class="admin-panel-actions"><button class="button primary" data-action="close-modal" type="button">Close preview</button></footer></article></div>`;
  }

  function openAdminReport(id){const row=(adminCache.reports||[]).find(item=>String(item.id)===String(id));if(!row)return;$('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><section class="modal admin-view-panel"><header class="admin-panel-head"><div><span class="eyebrow">REPORT #${row.id}</span><h2>${safe(row.reason)}</h2><p>${adminStatus(row.priority)} ${adminStatus(row.status)}</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close report details">${icon('x')}</button></header><div class="admin-panel-body"><section class="admin-detail-grid"><div><span>Reporter</span><strong>${safe(row.reporter)}</strong></div><div><span>Reporter email</span><strong>${safe(row.reporter_email||'Not available')}</strong></div><div><span>Target type</span><strong>${safe(titleCase(row.target_type))}</strong></div><div><span>Target ID</span><strong>${safe(row.target_id||'Not supplied')}</strong></div><div><span>Submitted</span><strong>${safe(adminDate(row.created_at))}</strong></div><div><span>Status</span><strong>${safe(titleCase(row.status))}</strong></div></section><section class="admin-panel-section"><span class="eyebrow">DESCRIPTION / EVIDENCE</span><p>${safe(row.description)}</p></section></div><footer class="admin-panel-actions"><button class="button secondary" data-action="close-modal" type="button">Close</button><span></span>${row.status==='submitted'?`<button class="button secondary" data-admin-confirm="report_status" data-id="${row.id}" data-status="under_review" data-title="Mark report under review" type="button">Under review</button>`:''}<button class="button primary" data-admin-confirm="report_status" data-id="${row.id}" data-status="resolved" data-title="Resolve report" type="button">Resolve</button><button class="button secondary" data-admin-confirm="report_status" data-id="${row.id}" data-status="rejected" data-title="Reject report" type="button">Reject</button></footer></section></div>`;}

  async function openAdminTicket(id){try{const data=await request(`${endpoints.admin}?view=ticket&id=${encodeURIComponent(id)}`),t=data.ticket;const messages=(data.messages||[]).map(row=>`<div class="support-message ${Number(row.is_admin)?'admin-reply':''}"><strong>${safe(row.author)}</strong><p>${safe(row.message)}</p><small>${safe(adminDate(row.created_at))}</small></div>`).join('');$('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><form id="adminSupportForm" class="modal admin-view-panel" data-id="${t.id}"><header class="admin-panel-head"><div><span class="eyebrow">SUPPORT TICKET · ${safe(t.reference_code)}</span><h2>${safe(t.subject)}</h2><p>${safe(t.user_name)} · ${adminStatus(t.status)}</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close support ticket">${icon('x')}</button></header><div class="admin-panel-body"><section class="admin-detail-grid"><div><span>User</span><strong>${safe(t.user_name)}</strong></div><div><span>Email</span><strong>${safe(t.email)}</strong></div><div><span>Role</span><strong>${safe(titleCase(t.role))}</strong></div><div><span>Category</span><strong>${safe(t.ticket_type)}</strong></div><div><span>Created</span><strong>${safe(adminDate(t.created_at))}</strong></div><div><span>Reference</span><strong>${safe(t.reference_code)}</strong></div></section><section class="admin-panel-section"><span class="eyebrow">ORIGINAL MESSAGE</span><p>${safe(t.message)}</p></section><section class="admin-panel-section"><span class="eyebrow">RESPONSE HISTORY</span><div class="support-thread">${messages||'<p>No replies yet.</p>'}</div></section><div class="form-grid"><label>Status<select id="adminTicketStatus">${['open','in_progress','resolved','closed'].map(x=>`<option value="${x}" ${t.status===x?'selected':''}>${titleCase(x)}</option>`).join('')}</select></label><label>Priority<select id="adminTicketPriority">${['low','normal','high','critical'].map(x=>`<option value="${x}" ${t.priority===x?'selected':''}>${titleCase(x)}</option>`).join('')}</select></label><label class="full">Reply<textarea id="adminTicketReply" rows="5" placeholder="Write a clear response to the user…"></textarea></label></div><p id="adminTicketError" class="form-error"></p></div><footer class="admin-panel-actions"><button class="button secondary" data-action="close-modal" type="button">Cancel</button><span></span><button class="button primary" type="submit">Update ticket</button></footer></form></div>`;}catch(error){toast(error.message,'error');}}

  function openAdminConfirmation(button){const action=button.dataset.adminConfirm,id=button.dataset.id,status=button.dataset.status||'',title=button.dataset.title||'Confirm administrator action';const needsReason=['user_status','listing_status'].includes(action)&&status!=='active';$('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><form id="adminConfirmForm" class="modal admin-confirm-modal" data-admin-action="${safe(action)}" data-id="${safe(id)}" data-status="${safe(status)}"><header class="modal-head"><div><span class="eyebrow">SECURE CONFIRMATION</span><h2>${safe(title)}</h2><p>This protected action will be recorded in the administrator audit log.</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Cancel action">${icon('x')}</button></header><label>Admin reason ${needsReason?'(required)':'(optional)'}<textarea id="adminConfirmReason" rows="4" ${needsReason?'required':''} placeholder="Explain why this action is necessary…"></textarea></label><p id="adminConfirmError" class="form-error"></p><div class="modal-actions"><button class="button secondary" data-action="close-modal" type="button">Cancel</button><button class="button ${['blocked','deleted'].includes(status)||action==='notice_delete'?'danger':'primary'}" type="submit">Confirm action</button></div></form></div>`;}

  function openAdminSettingConfirmation(key,value,title){$('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="close-modal"><form id="adminSettingConfirmForm" class="modal admin-confirm-modal" data-key="${safe(key)}" data-value="${safe(value)}"><header class="modal-head"><div><span class="eyebrow">SYSTEM CONFIRMATION</span><h2>${safe(title)}</h2><p>This platform-wide change will be saved to MySQL and recorded in the audit log.</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Cancel setting change">${icon('x')}</button></header><div class="modal-actions"><button class="button secondary" data-action="close-modal" type="button">Cancel</button><button class="button ${key==='maintenance_mode'&&value==='1'?'danger':'primary'}" type="submit">Confirm change</button></div></form></div>`;}

  async function refreshAdminPage(){closeModal();if(currentPage==='admin-users')return renderAdminUsers();if(currentPage==='admin-content')return renderAdminContent();if(currentPage==='admin-notices')return renderAdminNotices();if(currentPage==='admin-reports')return renderAdminReports();if(currentPage==='admin-support')return renderAdminSupport();return renderAdmin();}

  function renderAnnouncements() {
    $('#mainContent').innerHTML = `${pageHead('Announcements','Send relevant, role-aware platform updates without interrupting normal content publishing.','<button class="button secondary" data-nav="admin-notices" type="button">'+icon('bell-ring')+' Opening Notices</button>')}<section class="two-column"><form id="adminNotificationForm" class="panel"><span class="eyebrow">TARGETED ANNOUNCEMENT</span><h2 style="margin:8px 0 18px">Send a database notification</h2><div class="form-grid"><label>Audience<select id="adminNotificationAudience"><option value="all">All users</option><option value="student">Students</option><option value="company">Companies</option><option value="public">Public users</option></select></label><label>Priority<select id="adminNotificationPriority"><option value="normal">Normal</option><option value="important">Important</option><option value="critical">Critical</option></select></label><label class="full">Title<input id="adminNotificationTitle" required maxlength="220" placeholder="Clear announcement title"></label><label class="full">Message<textarea id="adminNotificationMessage" rows="7" required maxlength="600" placeholder="Write a concise platform update…"></textarea></label><div class="full"><button class="button primary" type="submit">${icon('megaphone')} Publish announcement</button></div></div></form><aside class="panel"><span class="eyebrow">PUBLISHING GUIDE</span><h2 style="margin:8px 0">Useful, targeted updates.</h2><p style="color:var(--muted)">Choose only the audience that needs this message. Critical priority is reserved for security, emergency and serious system updates.</p><div class="admin-guideline-list"><span>${icon('check')} Clear title and short message</span><span>${icon('check')} Correct role audience</span><span>${icon('check')} No private account information</span><span>${icon('check')} No repetitive broadcast spam</span></div><button class="button secondary wide" data-nav="admin-audit" type="button">View Admin Audit Logs</button></aside></section>`;
  }

  function renderPublicAnnouncements() {
    $('#mainContent').innerHTML=`${pageHead('Announcements','Official updates from the TREVORA community.')}<section class="panel"><span class="eyebrow">${safe($('#noticeLabel').textContent||'General')}</span><h2 style="margin:10px 0">${safe($('#noticeTitle').textContent||'TREVORA Notice')}</h2><div style="color:var(--muted)">${$('#noticeBody').innerHTML}</div><p class="fine-print" style="text-align:left">Published ${safe($('#noticeDate').textContent||'recently')}</p></section>`;
  }

  function openDetails(id) {
    const item = listingById(id);
    if (!item) return toast('That listing is no longer available.', 'error');
    $('#modalRoot').innerHTML = `<div class="modal-backdrop" data-action="close-modal"><article class="modal wide-modal" role="dialog" aria-modal="true" aria-labelledby="detailTitle"><header class="modal-head"><div><span class="eyebrow">${safe(modules[item.module]?.title)}</span><h2 id="detailTitle">Listing details</h2></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close details">${icon('x')}</button></header><div class="detail-layout">${imageMarkup(item)}<div class="detail-copy"><span class="tag gold">${safe(item.category)}</span><h2>${safe(item.title)}</h2><p>${safe(item.description)}</p><div class="detail-facts"><div><span>Price / terms</span><strong>${safe(item.price || 'Contact')}</strong></div><div><span>Location</span><strong>${safe(item.location || 'Campus-wide')}</strong></div><div><span>Posted by</span><strong>${safe(item.owner || 'TREVORA member')}</strong></div><div><span>Published</span><strong>${safe(relativeTime(item.created_at))}</strong></div></div><div class="modal-actions"><button class="button secondary" data-save="${safe(item.id)}" type="button">${appState.saved.includes(String(item.id))?'Remove saved':'Save item'}</button><button class="button primary" data-action="contact-owner" data-owner="${safe(item.owner || 'Member')}" type="button">Contact owner</button></div></div></div></article></div>`;
  }

  function allowedModules() {
    return publishIdsForRole(user?.role);
  }

  function openCreate(preferred = '') {
    const allowed = allowedModules();
    if (!allowed.length) return toast('Administrator accounts review content instead of publishing listings.', 'error');
    const selected = allowed.includes(preferred) ? preferred : (allowed.includes(currentPage) ? currentPage : allowed[0]);
    $('#modalRoot').innerHTML = `<div class="modal-backdrop" data-action="close-modal"><form id="createForm" class="modal" data-step="1" role="dialog" aria-modal="true"><header class="modal-head"><div><span class="eyebrow">Role-aware upload</span><h2>Create a listing</h2><p>Your ${safe(titleCase(user.role))} role can publish in ${allowed.length} TREVORA spaces.</p></div><button class="modal-close" data-action="close-modal" type="button" aria-label="Close create form">${icon('x')}</button></header><div class="create-progress"><span class="active">1<i>Module</i></span><b></b><span>2<i>Category</i></span><b></b><span>3<i>Details</i></span><b></b><span>4<i>Media</i></span></div><section class="create-step active" data-create-step="1"><span class="eyebrow">Step 1</span><h3>Choose where to publish</h3><div class="category-grid">${allowed.map(id=>`<button class="category-card ${id===selected?'selected':''}" data-create-module="${id}" type="button"><span>${icon(modules[id].icon)}</span><h3>${safe(modules[id].title)}</h3><p>${safe(modules[id].subtitle)}</p></button>`).join('')}</div><select id="createModule" class="hidden">${allowed.map(id=>`<option value="${id}" ${id===selected?'selected':''}>${modules[id].title}</option>`).join('')}</select></section><section class="create-step" data-create-step="2"><span class="eyebrow">Step 2</span><h3>Choose a category</h3><div id="createCategoryCards" class="category-grid"></div><select id="createCategory" class="hidden"></select></section><section class="create-step" data-create-step="3"><span class="eyebrow">Step 3</span><h3>Add clear details</h3><div class="form-grid"><label class="full">Title<input id="createTitle" required maxlength="120" placeholder="Make it specific and easy to understand"></label><label>Price / terms<input id="createPrice" placeholder="e.g. LKR 5,000 or Free"></label><label>Location<input id="createLocation" placeholder="Campus, city, online…"></label><label class="full">Description<textarea id="createDescription" rows="5" required maxlength="2000" placeholder="Add the details someone needs to decide…"></textarea></label></div></section><section class="create-step" data-create-step="4"><span class="eyebrow">Step 4</span><h3>Add a relevant image</h3><label>Image (optional)<input id="createImage" type="file" accept="image/jpeg,image/png,image/webp"><small>JPG, PNG or WebP · 120 × 120 minimum · maximum 5 MB</small></label><div id="createPreview" class="panel" style="margin-top:14px"><strong>Ready to publish</strong><p style="color:var(--muted);font-size:.76rem">Review your details with Back, or publish now.</p></div></section><p id="createError" class="form-error"></p><div class="modal-actions"><button class="button secondary" data-action="close-modal" type="button">Cancel</button><button id="createBack" class="button secondary hidden" data-action="create-back" type="button">Back</button><button id="createNext" class="button primary" data-action="create-next" type="button">Next ${icon('arrow-right')}</button><button id="createPublish" class="button primary hidden" type="submit">Publish listing</button></div></form></div>`;
    updateCreateCategories();
  }

  function updateCreateCategories() {
    const moduleId = $('#createModule')?.value;
    if (!moduleId || !$('#createCategory')) return;
    const categories=modules[moduleId].categories.filter(item=>item!=='All');
    $('#createCategory').innerHTML = categories.map(item=>`<option>${safe(item)}</option>`).join('');
    if($('#createCategoryCards'))$('#createCategoryCards').innerHTML=categories.map((item,index)=>`<button class="category-card ${index===0?'selected':''}" data-create-category="${safe(item)}" type="button"><span>${icon('bookmark')}</span><h3>${safe(item)}</h3><p>Select category</p></button>`).join('');
  }

  function setCreateStep(step){
    const form=$('#createForm');if(!form)return;const next=Math.max(1,Math.min(4,step));form.dataset.step=String(next);
    $$('.create-step',form).forEach(section=>section.classList.toggle('active',Number(section.dataset.createStep)===next));
    $$('.create-progress span',form).forEach((item,index)=>item.classList.toggle('active',index<next));
    $('#createBack').classList.toggle('hidden',next===1);$('#createNext').classList.toggle('hidden',next===4);$('#createPublish').classList.toggle('hidden',next!==4);
    if(next===4){$('#createPreview').innerHTML=`<strong>${safe($('#createTitle').value||'Untitled listing')}</strong><p style="color:var(--muted);font-size:.76rem">${safe(modules[$('#createModule').value].title)} · ${safe($('#createCategory').value)} · ${safe($('#createPrice').value||'Contact')}</p>`;}
  }

  function advanceCreate(){
    const step=Number($('#createForm')?.dataset.step||1);
    $('#createError').textContent='';
    if(step===3&&(!$('#createTitle').value.trim()||!$('#createDescription').value.trim())){$('#createError').textContent='Title and description are required before continuing.';return;}
    setCreateStep(step+1);
  }

  async function submitCreate(event) {
    event.preventDefault();
    const button = $('#createForm button[type="submit"]');
    button.disabled = true;
    button.textContent = 'Publishing…';
    $('#createError').textContent = '';
    try {
      let image = '';
      const moduleId = $('#createModule').value;
      const file = $('#createImage').files[0];
      if (file) {
        const form = new FormData();
        form.append('image', file);
        form.append('category', moduleId);
        const upload = await request(endpoints.upload, { method:'POST', body:form });
        image = upload.url;
      }
      await request(endpoints.listings, { method:'POST', body:{ module:moduleId, category:$('#createCategory').value, title:$('#createTitle').value.trim(), description:$('#createDescription').value.trim(), price:$('#createPrice').value.trim(), location:$('#createLocation').value.trim(), image } });
      const data = await request(endpoints.listings);
      serverListings = data.listings || [];
      closeModal();
      navigate(moduleId);
      toast('Your listing is now live.');
    } catch (error) {
      $('#createError').textContent = error.message;
      button.disabled = false;
      button.textContent = 'Publish listing';
    }
  }

  function openEditProfile() {
    openProfilePanel('edit');
  }

  function closeModal() { $('#modalRoot').innerHTML = ''; }

  function toggleSave(id) {
    const key = String(id);
    const index = appState.saved.indexOf(key);
    if (index >= 0) { appState.saved.splice(index,1); toast('Removed from saved items.'); }
    else { appState.saved.push(key); toast('Saved for later.'); }
    saveState();
    updateIdentity();
    if ($('#modalRoot').innerHTML) openDetails(id);
    else navigate(currentPage);
  }

  function contactOwner(owner) {
    closeModal();
    const existing = appState.conversations.find(item => item.name === owner);
    if (existing) activeConversation = existing.id;
    else {
      activeConversation = `c${Date.now()}`;
      appState.conversations.unshift({id:activeConversation,name:owner,role:'TREVORA member',messages:[{mine:false,text:'Start your conversation here. Please keep personal and payment details safe.',time:'Now'}]});
      saveState();
    }
    navigate('messages');
  }

  async function logout() {
    try { await request(endpoints.auth, { method:'POST', body:{action:'logout'} }); }
    catch (error) { console.warn(error.message); }
    clearInterval(notificationPoll);
    user = null;
    profilePayload = null;
    appState = initialState();
    serverListings = [];
    $('#authForm').reset();
    setAuthMode('login');
    setRole('student');
    try { const session=await request(endpoints.auth);csrf=session.csrf||csrf;$('meta[name="csrf-token"]').content=csrf; } catch(error){ console.warn(error.message); }
    showScreen('auth');
    toast('You have signed out safely.');
  }

  async function saveProfileForm(event) {
    event.preventDefault();
    const button=event.target.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Saving…';
    try {
      let photo=profilePayload.profile.profile?.photo||'';
      const file=$('#profilePhotoInput')?.files?.[0];
      if(file){const form=new FormData();form.append('image',file);form.append('category','profiles');const uploaded=await request(endpoints.upload,{method:'POST',body:form});photo=uploaded.url;}
      const body={action:'update',name:$('#editName').value.trim(),email:$('#editEmail').value.trim(),phone:$('#editPhone').value.trim(),address:$('#editAddress').value.trim(),bio:$('#editBio').value.trim(),skills:$('#editSkills').value.split(',').map(item=>item.trim()).filter(Boolean),photo};
      if(user.role==='student')Object.assign(body,{university:$('#editUniversity').value.trim(),faculty:$('#editFaculty').value.trim(),department:$('#editDepartment').value.trim(),semester:$('#editSemester').value.trim(),studentId:$('#editStudentId').value.trim(),dateOfBirth:$('#editDob').value});
      if(user.role==='company')Object.assign(body,{companyName:$('#editCompanyName').value.trim(),designation:$('#editDesignation').value.trim(),industry:$('#editIndustry').value.trim(),website:$('#editWebsite').value.trim()});
      await request(endpoints.profile,{method:'PUT',body});profileTab='details';profilePayload=await request(endpoints.profile);user=profilePayload.profile;updateIdentity();renderProfilePanel();toast('Profile updated successfully.');
    }catch(error){const target=$('#profileEditError');if(target)target.textContent=error.message;else toast(error.message,'error');button.disabled=false;button.textContent='Save changes';}
  }

  async function removeProfilePhoto(){
    try{const account=profilePayload.profile,d=account.profile||{};await request(endpoints.profile,{method:'PUT',body:{action:'update',name:account.name,email:account.email,phone:account.phone||'',photo:'',bio:d.bio||'',address:d.address||'',skills:d.skills||[]}});profilePayload=await request(endpoints.profile);user=profilePayload.profile;renderProfilePanel();updateIdentity();toast('Profile photo removed.');}catch(error){toast(error.message,'error');}
  }

  function openAccountAction(action){
    const label=action==='delete_account'?'Delete account':'Deactivate account';
    $('#modalRoot').innerHTML=`<div class="modal-backdrop panel-backdrop" data-action="profile-security-back"><form id="accountActionForm" class="modal" data-account-mode="${action}"><header class="modal-head"><div><span class="eyebrow">Security confirmation</span><h2>${label}</h2><p>This action signs the account out immediately.</p></div><button class="modal-close" data-action="profile-security-back" type="button">${icon('x')}</button></header><p style="color:var(--muted)">Enter your current password to confirm. ${action==='delete_account'?'The account will be soft-deleted so an administrator can recover it if needed.':'You will need administrator assistance to reactivate it.'}</p><label>Current password<input id="accountActionPassword" type="password" required autocomplete="current-password"></label><p id="accountActionError" class="form-error"></p><div class="modal-actions"><button class="button secondary" data-action="profile-security-back" type="button">Cancel</button><button class="button danger" type="submit">Confirm ${label.toLowerCase()}</button></div></form></div>`;
  }

  document.addEventListener('click', event => {
    const button = event.target.closest('button');
    const notificationCard=event.target.closest('[data-open-notification]');
    const backdropAction=event.target.closest('[data-action]');
    if(!button&&notificationCard)return openNotificationTarget(notificationCard.dataset.openNotification);
    if(!button&&backdropAction){if(backdropAction===event.target||event.target.classList.contains('modal-backdrop')){if(backdropAction.dataset.action==='close-modal')closeModal();if(backdropAction.dataset.action==='profile-security-back')openProfilePanel('security');}return;}
    if (!button) return;
    if (button.dataset.nav) return navigate(button.dataset.nav);
    if (button.dataset.authTab) return setAuthMode(button.dataset.authTab);
    if (button.dataset.role) return setRole(button.dataset.role);
    if (button.dataset.category) { activeCategory = button.dataset.category; bookPath=[]; return renderModule(currentPage); }
    if (button.dataset.details) return openDetails(button.dataset.details);
    if (button.dataset.save) return toggleSave(button.dataset.save);
    if (button.dataset.bookChoice) { bookPath.push(button.dataset.bookChoice); return renderBookFinder(); }
    if ('bookReset' in button.dataset) { activeCategory='Books';bookPath=[];return renderBookFinder(); }
    if (button.dataset.bookIndex !== undefined) { bookPath=bookPath.slice(0,Number(button.dataset.bookIndex));return renderBookFinder(); }
    if (button.dataset.conversation) { activeConversation=button.dataset.conversation;return renderMessages(); }
    if (button.dataset.notificationFilter) { notificationFilter=button.dataset.notificationFilter;return loadNotifications(); }
    if(button.dataset.notificationAction)return updateNotification(button.dataset.id,button.dataset.notificationAction);
    if(button.dataset.adminUser)return openAdminUser(button.dataset.adminUser);
    if(button.dataset.adminContent)return openAdminContent(button.dataset.adminContent);
    if(button.dataset.adminReport)return openAdminReport(button.dataset.adminReport);
    if(button.dataset.adminTicket)return openAdminTicket(button.dataset.adminTicket);
    if(button.dataset.adminConfirm)return openAdminConfirmation(button);
    if('adminNoticeNew' in button.dataset)return openAdminNoticeEditor();
    if(button.dataset.adminNoticeEdit)return openAdminNoticeEditor(button.dataset.adminNoticeEdit);
    if(button.dataset.adminNoticePreview)return openAdminNoticePreview(button.dataset.adminNoticePreview);
    if('adminNoticeDraftPreview' in button.dataset){const draft={title:$('#adminNoticeTitle').value.trim()||'Untitled notice',message:$('#adminNoticeMessage').value.trim()||'Add a message to preview.',type:$('#adminNoticeType').value,priority:$('#adminNoticePriority').value,publishedAt:$('#adminNoticePublish').value||new Date()};return openAdminNoticePreview(0,draft);}
    if(button.dataset.adminNoticeState){request(endpoints.admin,{method:'POST',body:{action:'notice_state',id:Number(button.dataset.id),mode:button.dataset.adminNoticeState}}).then(data=>{toast(data.message);renderAdminNotices();}).catch(error=>toast(error.message,'error'));return;}
    if(button.dataset.adminRole!==undefined){adminFilters.role=button.dataset.adminRole;adminFilters.status='all';return renderAdminUsers();}
    if(button.dataset.adminModule!==undefined){adminFilters.module=button.dataset.adminModule;adminFilters.status='all';return renderAdminContent();}
    if(button.dataset.adminStatus!==undefined){adminFilters.status=button.dataset.adminStatus;if(currentPage==='admin-users')return renderAdminUsers();if(currentPage==='admin-reports')return renderAdminReports();if(currentPage==='admin-support')return renderAdminSupport();}
    if(button.dataset.adminNoticeFilter!==undefined){adminNoticeFilter=button.dataset.adminNoticeFilter;return renderAdminNotices();}
    if(button.dataset.createModule){$('#createModule').value=button.dataset.createModule;$$('[data-create-module]').forEach(item=>item.classList.toggle('selected',item===button));updateCreateCategories();return;}
    if(button.dataset.createCategory){$('#createCategory').value=button.dataset.createCategory;$$('[data-create-category]').forEach(item=>item.classList.toggle('selected',item===button));return;}
    if(button.dataset.profileTab){profileTab=button.dataset.profileTab;return renderProfilePanel();}
    if(button.dataset.profileSummary){const target=button.dataset.profileSummary;if(['reviews','saved'].includes(target)){profileTab=target;return renderProfilePanel();}closeModal();return navigate(target);}
    if(button.dataset.accountAction)return openAccountAction(button.dataset.accountAction);
    switch (button.dataset.action) {
      case 'back-notice': showScreen('notice'); break;
      case 'toggle-password': { const input=$('#authPassword'); input.type=input.type==='password'?'text':'password';button.textContent=input.type==='password'?'Show':'Hide'; break; }
      case 'forgot-password': openForgotPassword(); break;
      case 'logout': logout(); break;
      case 'open-profile': openProfilePanel('details'); break;
      case 'open-notifications': openNotificationPanel(); break;
      case 'open-create': openCreate(button.dataset.module || ''); break;
      case 'close-modal': closeModal(); break;
      case 'profile-security-back': openProfilePanel('security'); break;
      case 'contact-owner': contactOwner(button.dataset.owner); break;
      case 'edit-profile': openEditProfile(); break;
      case 'profile-create': closeModal();openCreate();break;
      case 'create-next': advanceCreate();break;
      case 'create-back': setCreateStep(Number($('#createForm')?.dataset.step||1)-1);break;
      case 'profile-logout': closeModal();logout();break;
      case 'remove-profile-photo': removeProfilePhoto();break;
      case 'mark-all-read': markAllNotificationsRead();break;
      case 'view-all-notifications': notificationStatus='all';loadNotifications();break;
      case 'preview-notice': showScreen('notice');break;
    }
  });

  document.addEventListener('submit', async event => {
    if (event.target.id === 'authForm') return handleAuth(event);
    if (event.target.id === 'forgotPasswordForm') {
      event.preventDefault();
      const button=event.target.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Requesting…';
      try { const data=await request(endpoints.auth,{method:'POST',body:{action:'forgot_password',email:$('#forgotPasswordEmail').value.trim()}});closeModal();toast(data.message); }
      catch(error){$('#forgotPasswordError').textContent=error.message;button.disabled=false;button.textContent='Request recovery';}
      return;
    }
    if(event.target.id==='adminConfirmForm'){
      event.preventDefault();const form=event.target,button=form.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Applying…';
      try{const data=await request(endpoints.admin,{method:'POST',body:{action:form.dataset.adminAction,id:Number(form.dataset.id),status:form.dataset.status,reason:$('#adminConfirmReason').value.trim()}});toast(data.message);await refreshAdminPage();}
      catch(error){$('#adminConfirmError').textContent=error.message;button.disabled=false;button.textContent='Confirm action';}return;
    }
    if(event.target.id==='adminNoticeForm'){
      event.preventDefault();const form=event.target,button=form.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Saving…';$('#adminNoticeError').textContent='';
      try{const data=await request(endpoints.admin,{method:'POST',body:{action:'notice_save',id:Number(form.dataset.id),title:$('#adminNoticeTitle').value.trim(),message:$('#adminNoticeMessage').value.trim(),type:$('#adminNoticeType').value,priority:$('#adminNoticePriority').value,publishedAt:$('#adminNoticePublish').value.replace('T',' '),expiresAt:$('#adminNoticeExpiry').value.replace('T',' '),active:$('#adminNoticeActive').checked,pinned:$('#adminNoticePinned').checked}});toast(data.message);await loadNotice();closeModal();renderAdminNotices();}
      catch(error){$('#adminNoticeError').textContent=error.message;button.disabled=false;button.textContent='Save notice';}return;
    }
    if(event.target.id==='adminSupportForm'){
      event.preventDefault();const form=event.target,button=form.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Updating…';
      try{const data=await request(endpoints.admin,{method:'POST',body:{action:'support_update',id:Number(form.dataset.id),status:$('#adminTicketStatus').value,priority:$('#adminTicketPriority').value,reply:$('#adminTicketReply').value.trim()}});toast(data.message);closeModal();renderAdminSupport();}
      catch(error){$('#adminTicketError').textContent=error.message;button.disabled=false;button.textContent='Update ticket';}return;
    }
    if(event.target.id==='adminGeneralSettings'){
      event.preventDefault();const button=event.target.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Saving…';
      try{for(const [key,value] of [['website_name',$('#settingWebsiteName').value.trim()],['tagline',$('#settingTagline').value.trim()],['contact_email',$('#settingContactEmail').value.trim()]])await request(endpoints.admin,{method:'POST',body:{action:'setting_update',key,value}});toast('General settings saved successfully.');}
      catch(error){toast(error.message,'error');}finally{button.disabled=false;button.textContent='Save general settings';}return;
    }
    if(event.target.id==='adminSettingConfirmForm'){
      event.preventDefault();const form=event.target,button=form.querySelector('button[type="submit"]');button.disabled=true;
      try{const data=await request(endpoints.admin,{method:'POST',body:{action:'setting_update',key:form.dataset.key,value:form.dataset.value}});toast(data.message);closeModal();renderAdminSettings();}
      catch(error){toast(error.message,'error');button.disabled=false;}return;
    }
    if (event.target.id === 'createForm') return submitCreate(event);
    if (event.target.id === 'chatForm') {
      event.preventDefault();
      const input=$('#chatInput'),text=input.value.trim();
      if(!text)return;
      const conversation=appState.conversations.find(item=>item.id===activeConversation);
      conversation.messages.push({mine:true,text,time:new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'})});
      saveState();renderMessages();return;
    }
    if (event.target.id === 'profileEditForm') return saveProfileForm(event);
    if (event.target.id === 'passwordForm') {
      event.preventDefault();const button=event.target.querySelector('button[type="submit"]');const next=$('#newPassword').value;if(next!==$('#confirmNewPassword').value)return toast('New passwords do not match.','error');button.disabled=true;button.textContent='Changing…';
      try{await request(endpoints.profile,{method:'POST',body:{action:'change_password',currentPassword:$('#currentPassword').value,newPassword:next}});event.target.reset();toast('Password changed successfully.');}
      catch(error){toast(error.message,'error');}finally{button.disabled=false;button.textContent='Change password';}return;
    }
    if(event.target.id==='accountActionForm'){
      event.preventDefault();const mode=event.target.dataset.accountMode,button=event.target.querySelector('button[type="submit"]');button.disabled=true;
      try{await request(endpoints.profile,{method:'POST',body:{action:mode,password:$('#accountActionPassword').value}});user=null;profilePayload=null;clearInterval(notificationPoll);try{const session=await request(endpoints.auth);csrf=session.csrf||csrf;$('meta[name="csrf-token"]').content=csrf;}catch(refreshError){console.warn(refreshError.message);}showScreen('auth');setAuthMode('login');closeModal();toast('Account access has been disabled.');}
      catch(error){$('#accountActionError').textContent=error.message;button.disabled=false;}return;
    }
    if (event.target.id === 'supportForm') {
      event.preventDefault();
      const button=event.target.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Sending…';
      try { const data=await request(endpoints.support,{method:'POST',body:{type:$('#supportType').value,subject:$('#supportSubject').value.trim(),message:$('#supportMessage').value.trim()}});event.target.reset();toast(`Support request created: ${data.reference}`); }
      catch(error){toast(error.message,'error');}
      finally{button.disabled=false;button.textContent='Submit support request';} return;
    }
    if (event.target.id === 'noticeForm') {
      event.preventDefault();
      const button=event.target.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Publishing…';
      try { await request(endpoints.notices,{method:'POST',body:{title:$('#noticeFormTitle').value.trim(),message:$('#noticeFormMessage').value.trim(),type:$('#noticeFormType').value,priority:$('#noticeFormPriority').value}});await loadNotice();event.target.reset();toast('Opening notice published.'); }
      catch(error){toast(error.message,'error');}
      finally{button.disabled=false;button.textContent='Publish notice';} return;
    }
    if(event.target.id==='adminNotificationForm'){
      event.preventDefault();const button=event.target.querySelector('button[type="submit"]');button.disabled=true;button.textContent='Sending…';
      try{const data=await request(endpoints.notifications,{method:'POST',body:{action:'send',targetRole:$('#adminNotificationAudience').value,priority:$('#adminNotificationPriority').value,title:$('#adminNotificationTitle').value.trim(),message:$('#adminNotificationMessage').value.trim()}});event.target.reset();toast(`Notification sent to ${data.sent} accounts.`);loadNotificationBadge();}
      catch(error){toast(error.message,'error');}finally{button.disabled=false;button.innerHTML=`${icon('bell')} Send notification`;}return;
    }
  });

  document.addEventListener('change', event => {
    if (event.target.id === 'sortSelect') { activeSort=event.target.value;renderModule(currentPage); }
    if (event.target.id === 'createModule') updateCreateCategories();
    if (event.target.id === 'themeToggle') { appState.theme=event.target.checked?'light':'dark';applyPreferences();saveState(); }
    if (event.target.id === 'compactToggle') { appState.compact=event.target.checked;applyPreferences();saveState(); }
    if (event.target.id === 'motionToggle') { appState.reducedMotion=event.target.checked;applyPreferences();saveState(); }
    if (event.target.id === 'textSizeSelect') { appState.textSize=Number(event.target.value);applyPreferences();saveState(); }
    if(event.target.id==='notificationStatus'){notificationStatus=event.target.value;loadNotifications();}
    if(event.target.id==='notificationSort'){notificationSort=event.target.value;loadNotifications();}
    if(event.target.id==='adminRoleFilter'){adminFilters.role=event.target.value;return renderAdminUsers();}
    if(event.target.id==='adminModuleFilter'){adminFilters.module=event.target.value;return renderAdminContent();}
    if(event.target.id==='adminStatusFilter'){adminFilters.status=event.target.value;if(currentPage==='admin-users')return renderAdminUsers();if(currentPage==='admin-content')return renderAdminContent();if(currentPage==='admin-reports')return renderAdminReports();if(currentPage==='admin-support')return renderAdminSupport();}
    if(event.target.id==='adminSort'){adminFilters.sort=event.target.value;if(currentPage==='admin-users')return renderAdminUsers();if(currentPage==='admin-content')return renderAdminContent();}
    if(event.target.id==='maintenanceMode'){const value=event.target.checked?'1':'0';event.target.checked=!event.target.checked;return openAdminSettingConfirmation('maintenance_mode',value,value==='1'?'Enable maintenance mode?':'Disable maintenance mode?');}
    if(event.target.id==='openingNoticesEnabled'){request(endpoints.admin,{method:'POST',body:{action:'setting_update',key:'opening_notices_enabled',value:event.target.checked?'1':'0'}}).then(data=>toast(data.message)).catch(error=>toast(error.message,'error'));return;}
    if(event.target.id==='announcementsEnabled'){request(endpoints.admin,{method:'POST',body:{action:'setting_update',key:'announcements_enabled',value:event.target.checked?'1':'0'}}).then(data=>toast(data.message)).catch(error=>toast(error.message,'error'));return;}
    if(event.target.id==='settingUploadLimit'){request(endpoints.admin,{method:'POST',body:{action:'setting_update',key:'upload_limit_mb',value:event.target.value}}).then(data=>toast(data.message)).catch(error=>toast(error.message,'error'));return;}
    if(event.target.id==='profilePhotoInput'&&event.target.files[0]){const reader=new FileReader();reader.onload=()=>{const holder=$('.photo-editor .profile-photo');if(holder)holder.innerHTML=`<img src="${safe(reader.result)}" alt="Photo preview">`;};reader.readAsDataURL(event.target.files[0]);}
    if(event.target.id==='phoneVisibility'||event.target.id==='emailVisibility'){const d=profilePayload.profile.profile||{};request(endpoints.profile,{method:'PUT',body:{action:'update',name:user.name,email:user.email,phone:user.phone||'',phoneVisible:$('#phoneVisibility')?.checked??d.phoneVisible,emailVisible:$('#emailVisibility')?.checked??d.emailVisible}}).then(()=>toast('Privacy setting saved.')).catch(error=>toast(error.message,'error'));}
    if(event.target.dataset.notificationPref){appState.notificationPrefs=appState.notificationPrefs||{};appState.notificationPrefs[event.target.dataset.notificationPref]=event.target.checked;saveState();toast('Notification preference saved.');}
  });

  document.addEventListener('input', event => {
    if (event.target.id === 'conversationSearch') renderMessages();
    if(event.target.id==='moduleSearch'){moduleSearch=event.target.value;renderModule(currentPage);const input=$('#moduleSearch');if(input){input.focus();input.setSelectionRange(input.value.length,input.value.length);}}
    if(event.target.id==='notificationSearch'){notificationSearch=event.target.value;clearTimeout(event.target._searchTimer);event.target._searchTimer=setTimeout(loadNotifications,300);}
    if(event.target.id==='adminSearch'){clearTimeout(event.target._searchTimer);const value=event.target.value;event.target._searchTimer=setTimeout(()=>{adminFilters.q=value;if(currentPage==='admin-users')renderAdminUsers();if(currentPage==='admin-content')renderAdminContent();if(currentPage==='admin-reports')renderAdminReports();if(currentPage==='admin-support')renderAdminSupport();},350);}
  });

  $('#noticeAgree').addEventListener('change', event => { $('#continueBtn').disabled=!event.target.checked; });
  $('#continueBtn').addEventListener('click', () => user ? enterApp() : showScreen('auth'));
  $('#sideToggle').addEventListener('click', () => { appState.sidebarPinned=!appState.sidebarPinned;applyPreferences();saveState(); });
  $('#mobileMenu').addEventListener('click', () => setMobileMenu(!$('#sidebar').classList.contains('mobile-open')));
  $('#mobileMenuClose').addEventListener('click', () => setMobileMenu(false));
  $('#mobileNavBackdrop').addEventListener('click', () => setMobileMenu(false));
  $('#createBtn').addEventListener('click', () => user?.role==='admin' ? navigate('admin-notices') : openCreate());
  document.addEventListener('keydown', event => {
    const notificationCard=event.target.closest?.('[data-open-notification]');
    if(notificationCard&&(event.key==='Enter'||event.key===' ')){event.preventDefault();openNotificationTarget(notificationCard.dataset.openNotification);return;}
    if (event.key==='Escape') { closeModal();setMobileMenu(false); }
  });

  (async function init(){ hydrateIcons();const route=new URLSearchParams(location.search);setAuthMode(route.get('register')==='1'?'register':'login');setRole('student');await Promise.all([loadNotice(),detectSession()]);if(user?.role==='admin'||(user&&route.has('page')))await enterApp();else if(route.get('signin')==='1'||route.get('register')==='1')showScreen('auth');else showScreen('notice'); })();
})();
