(() => {
  'use strict';
  const $ = (s, root=document) => root.querySelector(s);
  const $$ = (s, root=document) => [...root.querySelectorAll(s)];
  const params = new URLSearchParams(location.search);
  const page = document.body.dataset.page || 'home';
  const state = {
    csrf: '', user: null, features: { notifications:false, reports:false, view_count:false }, listing: null, listings: [], total: 0, page: 1,
    tripTab: 'upcoming', adminTab: 'overview', verificationPage: 1, mobileNav: false,
    inbox: [], conversation: null, messagePoll: null, messageCount: 0, gallery: [], galleryIndex: 0, timer: null, selectedType: params.get('type') || 'all', compareListings: [],
  };
  const types = ['Bedspace','Room','Studio','Apartment','House','Condo','Boarding House','Dormitory'];
  const barangays = ['Poblacion','Obrero','Matina','Talomo','Buhangin','Lanang','Agdao','Sasa','Toril','Calinan','Mintal','Bago Gallera','Catalunan Grande','Maa','Bangkal','Bajada','Ecoland','Bucana','Tugbok','Cabantian','Panacan'];
  const fallbackPhotos = [
    'https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?w=1200&auto=format&fit=crop',
    'https://images.unsplash.com/photo-1502672260266-1c1ef2d93688?w=1200&auto=format&fit=crop',
    'https://images.unsplash.com/photo-1540518614846-7eded433c457?w=1200&auto=format&fit=crop',
  ];
  const peso = n => new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP',maximumFractionDigits:0}).format(Number(n||0));
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const fmtDate = value => value ? new Intl.DateTimeFormat('en-PH',{month:'short',day:'numeric',year:'numeric'}).format(new Date(`${String(value).slice(0,10)}T12:00:00`)) : '—';
  const dateKey = d => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;
  const today = () => dateKey(new Date());
  const addDays = n => { const d=new Date(); d.setDate(d.getDate()+n); return dateKey(d); };
  const pageUrl = name => `/${name}.html`;

  async function api(path, options={}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = new Headers(options.headers || {});
    if (method !== 'GET' && method !== 'HEAD') {
      if (state.csrf) headers.set('X-CSRF-Token', state.csrf);
      if (!(options.body instanceof FormData) && !headers.has('Content-Type')) headers.set('Content-Type','application/json');
    }
    const response = await fetch(`/api${path}`, { credentials:'same-origin', ...options, method, headers });
    let data;
    try { data = await response.json(); } catch { data = {}; }
    if (!response.ok) {
      const error = new Error(data.error || `Request failed (${response.status}).`);
      error.status = response.status; error.data = data; throw error;
    }
    return data;
  }
  const post = (path, body={}) => api(path,{method:'POST',body:JSON.stringify(body)});
  const patch = (path, body={}) => api(path,{method:'PATCH',body:JSON.stringify(body)});
  function toast(message, bad=false) {
    const root=$('#toast-root'); if(!root) return;
    root.innerHTML=`<div class="toast" role="status" style="${bad?'background:#843e37':''}">${esc(message)}</div>`;
    window.setTimeout(()=>{root.innerHTML='';},3600);
  }
  function loadingError(message) {
    $('#app').innerHTML=`<div class="container section"><div class="empty-state"><div class="empty-icon">⌁</div><h3>BOARDz is not connected yet</h3><p>${esc(message)}</p><p class="inline-note">Configure the Vercel environment variables and run the Supabase SQL setup. The app does not use browser storage as a substitute database.</p><button class="btn btn-outline" data-action="retry">Try again</button></div></div>`;
  }
  function renderHeader() {
    const isAdmin=state.user?.role==='admin';
    const nav=[['Explore',pageUrl('explore'),['home','explore','listing','checkout'].includes(page)],['Saved',pageUrl('saved'),page==='saved'],['My Trips',pageUrl('trips'),page==='trips'],['Messages',pageUrl('messages'),page==='messages']];
    if(state.user?.role==='host'||isAdmin) nav.push(['Host',pageUrl('host'),page==='host']);
    if(isAdmin) nav.push(['Admin',pageUrl('admin'),page==='admin']);
    $('#site-header').innerHTML=`<div class="header-inner">
      <a class="brand" href="/" aria-label="BOARDz Home">
  <img class="brand-logo" src="/assets/images/boardz_logo.png" alt="">
  <img class="brand-wordmark" src="/assets/images/boardz_landscape.png" alt="BOARDz">
</a>
      <nav class="main-nav ${state.mobileNav?'open':''}" aria-label="Main navigation">${nav.map(([label,url,active])=>`<a href="${url}" class="${active?'active':''}">${label}</a>`).join('')}</nav>
      <button class="mobile-menu" aria-label="Toggle menu" data-action="mobile-menu">☰</button>
      <div class="header-actions">${state.user?`${state.features.notifications?`<button class="notification-trigger" data-action="notifications-open" aria-label="Open notifications">♧<span id="notification-count" class="notification-count" hidden></span></button>`:''}<span class="user-label">${esc(state.user.full_name.split(' ')[0])}${state.user.verification_status==='Verified'?' ✓':''}</span><button class="btn btn-outline btn-small" data-action="logout">Log out</button>`:`<a class="btn btn-quiet btn-small" href="/auth.html">Log in</a><a class="btn btn-primary btn-small" href="/auth.html?mode=register">Sign up</a>`}</div>
    </div>`;
    if(state.user&&state.features.notifications){api('/notifications').then(data=>{const badge=$('#notification-count');const unread=Number(data.unread_count||0);if(badge){badge.hidden=!unread;badge.textContent=unread>99?'99+':String(unread);}}).catch(()=>{});}
  }
  function renderFooter() {
    $('#site-footer').innerHTML=`<div class="footer-inner"><div><div class="footer-brand">BOARDz</div><p class="footer-copy">A better way to find a place in Davao City. Curated rentals, verified hosts, and a clearer reservation experience.</p></div><div class="footer-links"><a href="/explore.html">Explore</a><a href="/host.html">List a place</a><a href="/trips.html">My Trips</a><a href="/messages.html">Messages</a><a href="/privacy.html">Privacy</a><a href="/terms.html">Terms</a><a href="/rental-guidelines.html">Rental guidelines</a>${state.user?.role==='admin'?'<a href="/admin.html">Admin</a>':''}</div></div><div class="container" style="margin-top:22px;color:#79918f;font-size:10px">© ${new Date().getFullYear()} BOARDz · Davao City, Philippines</div>`;
  }
  function verifyBanner() {
    if(state.user && state.user.role!=='admin' && state.user.verification_status!=='Verified') {
      return `<div class="verify-banner"><div><strong>${state.user.verification_status==='Rejected'?'Your ID verification was rejected.':'Verify your ID to start booking.'}</strong><br><span class="inline-note">Your account is ${esc(state.user.verification_status)}. ${state.user.verification_status==='Rejected'?'Please contact BOARDz support for the next verification step.':'You can explore while an admin reviews your ID and selfie.'}</span></div></div>`;
    }
    return '';
  }
  function imageOf(item,index=0) { return item?.cover_url || item?.photos?.[0]?.url || fallbackPhotos[index%fallbackPhotos.length]; }
  function availabilityMarkup(item) {
    const a=item.availability||{status:'Available',booked_ranges:[]};
    const booked=a.status==='Booked';
    const ranges=Array.isArray(a.booked_ranges)?a.booked_ranges:[];
    const rangeText=ranges.slice(0,5).map(r=>`${fmtDate(r.start_date)} – ${fmtDate(r.end_date)}`).join(' · ');
    const detail=booked?`<strong>Available again on ${fmtDate(a.available_again)}</strong>${rangeText?`<span>Booked ranges: ${esc(rangeText)}</span>`:''}`:(rangeText?`<strong>Upcoming reservations</strong><span>${esc(rangeText)}</span>`:'');
    return `<div class="availability"><button class="availability-toggle ${booked?'booked':'available'}" data-action="toggle-availability" aria-expanded="false">● ${booked?'Booked':'Available'} <span>＋</span></button><div class="availability-detail">${detail||'<strong>Currently available</strong><span>No active reservations are recorded.</span>'}</div></div>`;
  }
  function listingCard(item,index=0) {
    const isSaved = !!item.is_favorite || page==='saved';
    return `<article class="listing-card">
      <div class="card-photo"><a href="/listing.html?id=${encodeURIComponent(item.id)}"><img loading="lazy" src="${esc(imageOf(item,index))}" alt="${esc(item.title)} rental in ${esc(item.barangay)}"></a>
      ${item.is_featured?'<span class="photo-label">Popular choice</span>':''}
      <button class="heart-btn ${isSaved?'saved':''}" aria-label="Save listing" data-action="favorite" data-id="${esc(item.id)}">${isSaved?'♥':'♡'}</button></div>
      <div class="card-body"><div class="card-meta"><span>${esc(item.property_type)} · ${esc(item.barangay)}</span><span class="rating">${Number(item.rating)>0?Number(item.rating).toFixed(1):'New'} ${item.review_count?`· ${item.review_count}`:''}</span></div>
      <a class="card-title" href="/listing.html?id=${encodeURIComponent(item.id)}">${esc(item.title)}</a><div class="card-location">${esc(item.street)}, ${esc(item.barangay)}, Davao City</div>
      <div class="amenity-line"><span>✦ ${item.bedrooms||0} bed</span><span>♧ ${item.bathrooms||0} bath</span><span>♙ ${item.max_guests||1} guest${Number(item.max_guests)>1?'s':''}</span>${item.host_verified?'<span class="verified">✓ Verified Host</span>':''}</div>
      <div class="card-bottom"><div><div class="price">${peso(item.monthly_rent)} <small>/ month</small></div>${item.host_verified?'<div class="verified">✓ Verified Host</div>':''}</div><div class="card-action-stack"><a href="/listing.html?id=${encodeURIComponent(item.id)}" class="text-link">View place →</a>${page==='explore'?`<button type="button" class="compare-toggle ${state.compareListings.some(x=>x.id===item.id)?'selected':''}" data-action="compare-listing" data-id="${esc(item.id)}">${state.compareListings.some(x=>x.id===item.id)?'✓ Added':'＋ Compare'}</button>`:''}</div></div>
      ${availabilityMarkup(item)}</div></article>`;
  }
  function categoryChips(active='all') {
    const labels=['All stays',...types];
    return `<div class="category-row">${labels.map((t,i)=>`<button class="category-chip ${active===(i===0?'all':t)?'active':''}" data-action="category" data-type="${esc(i===0?'all':t)}">${i===0?'⌂ ':''}${esc(t)}</button>`).join('')}</div>`;
  }
  function searchForm(values={}) {
    return `<form class="search-panel" data-form="search">
      <div class="search-field"><label>Where in Davao?</label><input name="q" placeholder="USEP, Abreeza, Ecoland…" value="${esc(values.q||'')}" aria-label="Location"></div>
      <div class="search-field"><label>Check-in</label><input type="date" name="check_in" min="${today()}" value="${esc(values.check_in||'')}"></div>
      <div class="search-field"><label>Check-out</label><input type="date" name="check_out" min="${today()}" value="${esc(values.check_out||'')}"></div>
      <div class="search-field"><label>Guests</label><select name="guests">${[1,2,3,4,5,6,7,8].map(n=>`<option value="${n}" ${Number(values.guests||1)===n?'selected':''}>${n} guest${n>1?'s':''}</option>`).join('')}</select></div>
      <div class="search-field"><label>Property type</label><select name="type"><option value="all">Any type</option>${types.map(t=>`<option ${values.type===t?'selected':''}>${esc(t)}</option>`).join('')}</select></div>
      <button class="btn btn-primary search-submit">Search places →</button>
    </form>`;
  }
  async function loadListings(query={}) {
    const qs=new URLSearchParams();
    Object.entries(query).forEach(([k,v])=>{if(v!==''&&v!==null&&v!==undefined)qs.set(k,String(v));});
    const result=await api(`/listings${qs.toString()?`?${qs}`:''}`);
    state.listings=result.items||[];state.total=result.total||0;state.page=result.page||1;
    return result;
  }
  async function renderHome() {
    const app=$('#app');
    const result=await loadListings({limit:24,sort:'recommended'});
    const popular=[...state.listings].sort((a,b)=>Number(b.is_featured)-Number(a.is_featured)||b.rating-a.rating).slice(0,3);
    const verified=state.listings.filter(x=>x.host_verified).slice(0,3);
    const budget=state.listings.filter(x=>x.monthly_rent<5000).slice(0,3);
    app.innerHTML=`<section class="hero"><div class="hero-content"><div class="eyebrow">YOUR NEXT ADDRESS IN DAVAO CITY</div><h1>Find a place that feels like yours.</h1><p>Discover carefully selected bedspaces, rooms, studios, apartments, houses, and condos across Davao.</p>${searchForm({})}<div class="hero-note">✓ Verified hosts&nbsp;&nbsp; · &nbsp;₱ Philippine peso pricing&nbsp;&nbsp; · &nbsp; Clear reservation status</div></div></section>
      <div class="container"><section class="section"><div class="section-head"><div><h2>Explore by stay type</h2><p>Find the right space for your next chapter.</p></div></div>${categoryChips('all')}</section>
      <section class="section"><div class="section-head"><div><h2>Popular in Davao City</h2><p>Places renters are looking at right now.</p></div><a class="text-link" href="/explore.html">See all places →</a></div><div class="listing-grid">${popular.length?popular.map(listingCard).join(''):'<div class="empty-state">No published listings yet.</div>'}</div></section>
      <section class="section"><div class="split-feature"><div class="feature-panel"><div><div class="eyebrow">A MORE TRUSTED RENTAL EXPERIENCE</div><h3>Book with more confidence.</h3><p>Hosts complete ID verification, reservations have clear statuses, and payment receipts stay available in My Trips.</p></div><a class="btn btn-outline" style="width:max-content" href="/explore.html">Explore Davao homes</a></div><div class="feature-side"><div class="eyebrow" style="color:#a77a4a">FOR PROPERTY OWNERS</div><h3>Have a space to share?</h3><p>Reach students, professionals, and families looking for their next home in Davao City.</p><a class="text-link" href="/host.html">Become a BOARDz host →</a></div></div></section>
      <section class="section"><div class="section-head"><div><h2>Verified hosts</h2><p>Listings managed by ID-verified hosts.</p></div><a href="/explore.html?verified_host=1" class="text-link">Explore verified places →</a></div><div class="listing-grid">${verified.length?verified.map(listingCard).join(''):'<div class="empty-state">Verified listings will appear here.</div>'}</div></section>
      <section class="section"><div class="section-head"><div><h2>Under ₱5,000 per month</h2><p>Affordable options for students and young professionals.</p></div><a href="/explore.html?max_price=5000" class="text-link">See budget stays →</a></div><div class="listing-grid">${budget.length?budget.map(listingCard).join(''):'<div class="empty-state">No budget listings are available right now.</div>'}</div></section></div>`;
  }
  function readExploreFilters() {
    return {
      q:params.get('q')||'',type:params.get('type')||'all',barangay:params.get('barangay')||'all',
      min_price:params.get('min_price')||0,max_price:params.get('max_price')||25000,
      rating:params.get('rating')||0,verified_host:params.get('verified_host')||'',amenities:params.get('amenities')||'',sort:params.get('sort')||'recommended',
      check_in:params.get('check_in')||'',check_out:params.get('check_out')||'',guests:params.get('guests')||1,page:params.get('page')||1,
    };
  }
  function countExploreFilters(filters) {
    let count=0;
    if(filters.q) count++;
    if(filters.type!=='all') count++;
    if(filters.barangay!=='all') count++;
    if(Number(filters.min_price)>0||Number(filters.max_price)<25000) count++;
    if(Number(filters.rating)>0) count++;
    if(filters.verified_host==='1') count++;
    if(filters.amenities) count+=filters.amenities.split(',').filter(Boolean).length;
    if(Number(filters.guests)>1) count++;
    if(filters.check_in&&filters.check_out) count++;
    return count;
  }
  function exploreFilterChips(filters, amenityItems) {
    const chips=[];
    if(filters.q) chips.push(['q',filters.q,`Search: ${filters.q}`]);
    if(filters.type!=='all') chips.push(['type',filters.type,filters.type]);
    if(filters.barangay!=='all') chips.push(['barangay',filters.barangay,filters.barangay]);
    if(Number(filters.min_price)>0||Number(filters.max_price)<25000) chips.push(['price','',`${peso(filters.min_price)} – ${peso(filters.max_price)}`]);
    if(Number(filters.rating)>0) chips.push(['rating','',`${filters.rating}+ rating`]);
    if(filters.verified_host==='1') chips.push(['verified_host','', 'Verified hosts']);
    if(Number(filters.guests)>1) chips.push(['guests','',`${filters.guests}+ guests`]);
    if(filters.check_in&&filters.check_out) chips.push(['dates','',`${fmtDate(filters.check_in)} – ${fmtDate(filters.check_out)}`]);
    if(filters.amenities) filters.amenities.split(',').filter(Boolean).forEach(id=>{
      const amenity=amenityItems.find(a=>String(a.id)===String(id));
      chips.push(['amenities',id,amenity?.name||'Amenity']);
    });
    if(!chips.length) return '<span class="filter-hint">Showing all published places across Davao City.</span>';
    return chips.map(([key,value,label])=>`<button type="button" class="active-filter-chip" data-action="remove-filter" data-filter="${esc(key)}" data-value="${esc(value)}"><span>${esc(label)}</span><b aria-hidden="true">×</b></button>`).join('');
  }
  function compareDockMarkup() {
    if(!state.compareListings.length) return '';
    return `<div class="compare-dock" id="compare-dock"><div><strong>${state.compareListings.length} of 3 places selected</strong><span>Compare rent, location and features side by side.</span></div><div class="compare-dock-actions"><button class="btn btn-outline btn-small" type="button" data-action="compare-clear">Clear</button><button class="btn btn-primary btn-small" type="button" data-action="compare-view" ${state.compareListings.length<2?'disabled':''}>Compare places</button></div></div>`;
  }
  function openCompareModal() {
    if(state.compareListings.length<2){toast('Select at least two places to compare.',true);return;}
    const rows=[
      ['Monthly rent',x=>`${peso(x.monthly_rent)} / month`],
      ['Property type',x=>x.property_type||'—'],
      ['Location',x=>`${x.barangay||'—'}, Davao City`],
      ['Bedrooms',x=>String(x.bedrooms??'—')],
      ['Bathrooms',x=>String(x.bathrooms??'—')],
      ['Guest capacity',x=>`${x.max_guests||1} guest(s)`],
      ['Guest rating',x=>Number(x.rating)>0?`${Number(x.rating).toFixed(1)} / 5`:'Not rated yet'],
      ['Host verification',x=>x.host_verified?'Verified host':'Not verified'],
      ['Availability',x=>x.availability?.status||'Not available'],
    ];
    $('#modal-root').innerHTML=`<div class="modal-backdrop compare-backdrop" data-action="modal-backdrop"><div class="modal-card elegant-modal compare-modal"><div class="modal-top"><div><div class="eyebrow">SIDE-BY-SIDE</div><h2>Compare your places</h2><p class="muted">Review the details before choosing your next stay.</p></div><button class="modal-close" data-action="close-modal" aria-label="Close comparison">×</button></div><div class="compare-table-wrap"><table class="compare-table"><thead><tr><th>Details</th>${state.compareListings.map(x=>`<th><img src="${esc(imageOf(x))}" alt=""><strong>${esc(x.title)}</strong><button type="button" class="compare-remove" data-action="compare-remove" data-id="${esc(x.id)}">Remove</button></th>`).join('')}</tr></thead><tbody>${rows.map(([label,value])=>`<tr><th>${label}</th>${state.compareListings.map(x=>`<td>${esc(value(x))}</td>`).join('')}</tr>`).join('')}</tbody></table></div><div class="modal-actions"><button type="button" class="btn btn-outline" data-action="compare-clear">Clear comparison</button><button type="button" class="btn btn-primary" data-action="close-modal">Done</button></div></div></div>`;
  }
  async function renderExplore() {
    const filters=readExploreFilters();state.selectedType=filters.type;
    const [{items:amenityItems=[]},result]=await Promise.all([api('/amenities'),loadListings({...filters,limit:12})]);
    const items=result.items||[];
    const selectedAmenities=filters.amenities?filters.amenities.split(','):[];
    const activeCount=countExploreFilters(filters);
    const priceMin=Math.max(0,Number(filters.min_price)||0);
    const priceMax=Math.max(priceMin+500,Number(filters.max_price)||25000);
    const filterPanel=`<aside class="filter-panel" id="filter-panel" aria-label="Filter places">
      <div class="filter-panel-header"><div><span class="filter-kicker">REFINE YOUR SEARCH</span><h2>Filter places <span class="filter-count-badge">${activeCount}</span></h2><p>Find a place that fits your budget and routine.</p></div><button type="button" class="filter-close" data-action="filter-close" aria-label="Close filters">×</button></div>
      <form data-form="filters" class="filter-form"><input type="hidden" name="sort" value="${esc(filters.sort)}">
        <div class="filter-panel-scroll">
          <div class="filter-group filter-keyword"><h4>Search by name or landmark</h4><div class="filter-search-wrap"><span aria-hidden="true">⌕</span><input type="search" name="q" value="${esc(filters.q)}" placeholder="USEP, Abreeza, Ecoland…" autocomplete="off"></div></div>
          <div class="filter-group"><h4>Location</h4><select name="barangay" class="filter-select">${['all',...barangays].map(b=>`<option value="${esc(b)}" ${filters.barangay===b?'selected':''}>${b==='all'?'All barangays':esc(b)}</option>`).join('')}</select></div>
          <div class="filter-group"><div class="filter-group-heading"><h4>Monthly price</h4><span class="filter-group-note">PHP / month</span></div>
            <div class="price-input-grid"><label>Minimum <span class="currency-input"><b>₱</b><input type="number" name="min_price" data-price-number="min" min="0" max="30000" step="500" value="${priceMin}"></span></label><label>Maximum <span class="currency-input"><b>₱</b><input type="number" name="max_price" data-price-number="max" min="500" max="30000" step="500" value="${priceMax}"></span></label></div>
            <div class="price-range-controls"><input type="range" min="0" max="30000" step="500" value="${priceMin}" data-price-range="min" aria-label="Minimum monthly price"><input type="range" min="500" max="30000" step="500" value="${priceMax}" data-price-range="max" aria-label="Maximum monthly price"></div>
            <div class="price-range-caption"><span>₱0</span><strong id="price-range-label">${peso(priceMin)} – ${priceMax>=30000?'₱30,000+':peso(priceMax)}</strong><span>₱30k+</span></div>
          </div>
          <div class="filter-group"><div class="filter-group-heading"><h4>Property type</h4><span class="filter-group-note">Choose one</span></div><div class="property-type-options">${types.map(t=>`<label class="property-type-option ${filters.type===t?'selected':''}"><input type="radio" name="type" value="${esc(t)}" ${filters.type===t?'checked':''}><span>${esc(t)}</span></label>`).join('')}<label class="property-type-option ${filters.type==='all'?'selected':''}"><input type="radio" name="type" value="all" ${filters.type==='all'?'checked':''}><span>Any type</span></label></div></div>
          <div class="filter-group"><h4>Guests</h4><select name="guests" class="filter-select">${[1,2,3,4,5,6,7,8].map(n=>`<option value="${n}" ${Number(filters.guests)===n?'selected':''}>${n===1?'1 guest':`${n}+ guests`}</option>`).join('')}</select></div>
          <div class="filter-group"><h4>Availability dates</h4><div class="date-filter-grid"><label>Check-in<input type="date" name="check_in" min="${today()}" value="${esc(filters.check_in)}"></label><label>Check-out<input type="date" name="check_out" min="${filters.check_in||today()}" value="${esc(filters.check_out)}"></label></div><p class="filter-helper">Choose both dates to hide places already reserved for that period.</p></div>
          <div class="filter-group"><div class="filter-group-heading"><h4>Amenities</h4><span class="filter-group-note">Select any</span></div><div class="amenity-filter-list">${amenityItems.slice(0,20).map(a=>`<label class="amenity-option"><input type="checkbox" name="amenities" value="${esc(a.id)}" ${selectedAmenities.includes(String(a.id))?'checked':''}><span class="amenity-check" aria-hidden="true">✓</span><span>${esc(a.name)}</span></label>`).join('')}</div></div>
          <div class="filter-group"><h4>Guest rating</h4><select name="rating" class="filter-select"><option value="0">Any rating</option>${[3,4,4.5].map(r=>`<option value="${r}" ${Number(filters.rating)===r?'selected':''}>${r}+ stars</option>`).join('')}</select></div>
          <label class="verified-filter"><input type="checkbox" name="verified_host" value="1" ${filters.verified_host==='1'?'checked':''}><span><strong>Verified hosts only</strong><small>Show listings from ID-verified hosts</small></span><i aria-hidden="true">✓</i></label>
        </div>
        <div class="filter-panel-footer"><button class="filter-clear-button" type="button" data-action="clear-filters">Clear all</button><button class="btn btn-primary" type="submit">Show places</button></div>
      </form>
    </aside><button type="button" class="filter-backdrop" data-action="filter-close" aria-label="Close filters"></button>`;
    const quickFilters=`<div class="quick-filter-row" aria-label="Popular filters"><span class="quick-filter-label">Quick picks</span><button type="button" class="quick-filter" data-action="quick-filter" data-quick="budget">Under ₱5,000</button><button type="button" class="quick-filter" data-action="quick-filter" data-quick="verified">Verified hosts</button><button type="button" class="quick-filter" data-action="quick-filter" data-quick="students">Student-friendly</button><button type="button" class="quick-filter" data-action="quick-filter" data-quick="family">Family stays</button></div>`;
    const showingStart=items.length?(Number(result.page||1)-1)*12+1:0;
    const showingEnd=(Number(result.page||1)-1)*12+items.length;
    $('#app').innerHTML=`<div class="container explore-page"><div class="explore-intro"><div class="eyebrow">BOARDz COLLECTION</div><h1>Find your place in Davao.</h1><p>Thoughtfully selected rooms, bedspaces and homes. Find the right fit for your next chapter.</p></div>${verifyBanner()}<div class="explore-category-wrap">${categoryChips(filters.type)}</div>${quickFilters}
      <div class="explore-toolbar"><div class="explore-result-copy"><strong>${Number(result.total).toLocaleString('en-PH')} places found</strong><span>${items.length?`Showing ${showingStart}–${showingEnd} of ${Number(result.total).toLocaleString('en-PH')}`:'Try adjusting your filters to see more places.'}</span></div><div class="explore-toolbar-actions"><button type="button" class="filter-open-button" data-action="filter-open" aria-controls="filter-panel"><span aria-hidden="true">☷</span> Filters ${activeCount?`<b>${activeCount}</b>`:''}</button><label class="sort-control"><span>Sort by</span><select class="sort-select" data-change="sort"><option value="recommended" ${filters.sort==='recommended'?'selected':''}>Recommended</option><option value="price_asc" ${filters.sort==='price_asc'?'selected':''}>Price: low to high</option><option value="price_desc" ${filters.sort==='price_desc'?'selected':''}>Price: high to low</option><option value="top_rated" ${filters.sort==='top_rated'?'selected':''}>Top rated</option><option value="newest" ${filters.sort==='newest'?'selected':''}>Newest</option></select></label></div></div>
      <div class="active-filters-row">${exploreFilterChips(filters,amenityItems)}</div>
      <div class="results-layout explore-results-layout">${filterPanel}<section class="explore-results"><div class="listing-grid">${items.length?items.map(listingCard).join(''):'<div class="empty-state explore-empty" style="grid-column:1/-1"><div class="empty-icon">⌕</div><h3>No places match those filters</h3><p>Try widening your budget, choosing another barangay, or clearing a filter.</p><button type="button" class="btn btn-outline" data-action="clear-filters">Clear all filters</button></div>'}</div>
      ${result.pages>1?`<div class="pagination"><span>Page ${result.page} of ${result.pages}</span><div><button class="btn btn-outline btn-small" data-action="page" data-page="${Math.max(1,Number(result.page)-1)}" ${Number(result.page)<=1?'disabled':''}>← Previous</button><button class="btn btn-outline btn-small" data-action="page" data-page="${Math.min(result.pages,Number(result.page)+1)}" ${Number(result.page)>=result.pages?'disabled':''}>Next →</button></div></div>`:''}<div id="compare-dock-root">${compareDockMarkup()}</div></section></div></div>`;
    syncPriceControls($('#filter-panel form'));
  }
  function syncPriceControls(form, source='') {
    if(!form) return;
    const minNumber=$('[data-price-number="min"]',form),maxNumber=$('[data-price-number="max"]',form);
    const minRange=$('[data-price-range="min"]',form),maxRange=$('[data-price-range="max"]',form);
    if(!minNumber||!maxNumber||!minRange||!maxRange) return;
    let min=Math.max(0,Math.min(30000,Number(minNumber.value)||0));
    let max=Math.max(500,Math.min(30000,Number(maxNumber.value)||25000));
    if(min>=max){if(source==='min'){max=Math.min(30000,min+500);maxNumber.value=max;}else{min=Math.max(0,max-500);minNumber.value=min;}}
    minNumber.value=min;maxNumber.value=max;minRange.value=min;maxRange.value=max;
    const label=$('#price-range-label',form);if(label)label.textContent=`${peso(min)} – ${max>=30000?'₱30,000+':peso(max)}`;
    form.style.setProperty('--price-min',`${min/30000*100}%`);
    form.style.setProperty('--price-max',`${max/30000*100}%`);
  }
  async function renderListing() {
    const id=params.get('id');if(!id){$('#app').innerHTML='<div class="container section"><div class="empty-state"><h3>Choose a listing to view</h3><a href="/explore.html" class="btn btn-primary">Explore places</a></div></div>';return;}
    const {item}=await api(`/listings/${encodeURIComponent(id)}`);state.listing=item;
    const photos=(item.photos||[]).slice(0,10);
    state.gallery=photos.length?photos:[{url:item.cover_url||fallbackPhotos[0],alt:item.title}];
    const galleryClass=state.gallery.length===1?'gallery-one':state.gallery.length===2?'gallery-two':state.gallery.length===3?'gallery-three':state.gallery.length===4?'gallery-four':'gallery-five';
    const visiblePhotos=state.gallery.slice(0,5);
    const galleryMarkup=`<div class="gallery ${galleryClass}">${visiblePhotos.map((p,i)=>`<button type="button" data-action="gallery-open" data-index="${i}" aria-label="View photo ${i+1}"><img src="${esc(p.url)}" alt="${esc(p.alt||item.title)}" loading="lazy">${i===4&&state.gallery.length>5?`<span class="gallery-more">+${state.gallery.length-5} photos</span>`:''}</button>`).join('')}</div><div class="gallery-count">${state.gallery.length} ${state.gallery.length===1?'photo':'photos'}</div>`;
    const reviewCounts=[5,4,3,2,1].map(r=>({r,count:item.reviews.filter(v=>Math.round(Number(v.rating))===r).length}));
    const maxReview=Math.max(1,...reviewCounts.map(v=>v.count));
    $('#app').innerHTML=`<div class="container detail-layout"><div>${galleryMarkup}
      <div class="detail-title-row"><div><div class="eyebrow" style="color:var(--teal)">${esc(item.property_type)} · DAVAO CITY</div><h1>${esc(item.title)}</h1><div class="detail-sub">${esc(item.street)}, ${esc(item.barangay)}, Davao City, Philippines</div><div class="listing-map-actions"><a class="text-link" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent([item.barangay,"Davao City","Philippines"].filter(Boolean).join(", "))}">View approximate area on Google Maps ↗</a><span class="inline-note">Exact property location is shared by the host when appropriate.</span></div><div style="margin-top:8px"><span class="rating">${item.review_count?Number(item.rating).toFixed(1):'New'}</span> <span class="muted">${item.review_count?`${item.review_count} reviews`:'No reviews yet'}</span> ${item.host_verified?'<span class="verified" style="margin-left:9px">✓ Verified Host</span>':''}</div></div><div class="detail-actions"><button class="btn btn-outline btn-small" data-action="favorite" data-id="${esc(item.id)}">${item.is_favorite?'♥ Saved':'♡ Save'}</button><button class="btn btn-outline btn-small" data-action="share">↗ Share</button>${state.features.reports&&state.user&&["renter","host"].includes(state.user.role)&&state.user.id!==item.host_id?`<button class="btn btn-quiet btn-small" data-action="report-listing" data-id="${esc(item.id)}">Report</button>`:""}</div></div>
      <nav class="anchor-nav"><a href="#overview">Overview</a><a href="#amenities">Amenities</a><a href="#availability">Availability</a><a href="#reviews">Reviews</a><a href="#host">Host</a></nav>
      ${verifyBanner()}
      <section class="detail-section" id="overview"><h2>About this place</h2><p>${esc(item.description)}</p><div class="amenity-line"><span>♙ Up to ${item.max_guests} guests</span><span>▣ ${item.bedrooms} bedroom(s)</span><span>♧ ${item.bathrooms} bathroom(s)</span></div></section>
      <section class="detail-section" id="amenities"><h2>What this place offers</h2><div class="amenity-grid">${(item.amenities||[]).map(a=>`<div class="amenity-item"><span class="amenity-icon">✦</span>${esc(a.name)}</div>`).join('')||'<p class="muted">Amenities have not been listed yet.</p>'}</div></section>
      <section class="detail-section" id="availability"><h2>Availability</h2>${availabilityMarkup(item)}<p class="inline-note">Availability is calculated from confirmed, reserved, and unexpired On Hold reservations.</p><div class="calendar-ranges">${(item.availability.booked_ranges||[]).map(r=>`<span>${fmtDate(r.start_date)} – ${fmtDate(r.end_date)}</span>`).join('')}</div></section>
      <section class="detail-section" id="reviews"><h2>Guest reviews</h2><div class="review-summary"><div class="review-score"><strong>${item.review_count?Number(item.rating).toFixed(1):'—'}</strong><div class="muted">${item.review_count} reviews</div></div><div>${reviewCounts.map(v=>`<div class="rating-row"><span>${v.r} stars</span><div class="rating-track"><span style="width:${v.count/maxReview*100}%"></span></div><span>${v.count}</span></div>`).join('')}</div></div>${item.reviews.length?item.reviews.map(r=>`<div class="review-card"><strong>${esc(r.renter_name)}</strong> <span class="rating">${Number(r.rating).toFixed(1)}</span><div class="inline-note">${fmtDate(r.created_at)}</div><p><strong>${esc(r.title||'Guest review')}</strong><br>${esc(r.body)}</p></div>`).join(''):'<p class="muted">No guest reviews yet. Reviews are available after a confirmed stay has ended.</p>'}</section>
      <section class="detail-section" id="host"><h2>Your host</h2><div class="host-card"><div class="host-avatar">${esc((item.host_name||'H').charAt(0))}</div><div><strong>${esc(item.host_name)}</strong><div class="inline-note">${item.host_verified?'<span class="verified">✓ Identity verified host</span>':'Host verification pending'}</div></div></div><p class="inline-note">ID-verified renters can contact the host before making a reservation.</p>${state.user?.role==='renter'&&state.user.verification_status==='Verified'?`<button class="btn btn-primary btn-small" data-action="start-listing-chat" data-listing="${esc(item.id)}" data-recipient="${esc(item.host_id)}">Contact host</button>`:state.user?.role==='renter'?'<span class="inline-note">Verify your ID to contact this host, even before booking.</span>':state.user?.role==='admin'?'<span class="inline-note">Use Admin → Messages for user support.</span>':!state.user?'<a class="btn btn-outline btn-small" href="/auth.html">Log in to contact host</a>':''}</section>
      </div><aside class="booking-card"><div class="booking-price">${peso(item.monthly_rent)} <small>/ month</small></div><div class="muted" style="font-size:11px;margin:3px 0 8px">Monthly rent · Philippine peso</div>${availabilityMarkup(item)}<form data-form="reserve" id="reserve-form"><label>Check-in</label><input type="date" name="start_date" min="${today()}" required value="${esc(params.get('check_in')||'')}"><label>Check-out</label><input type="date" name="end_date" min="${today()}" required value="${esc(params.get('check_out')||'')}"><label>Guests</label><select name="guests">${Array.from({length:item.max_guests},(_,i)=>`<option value="${i+1}">${i+1} guest${i?'s':''}</option>`).join('')}</select><div class="price-lines"><div class="price-line"><span>Rent per month</span><strong>${peso(item.monthly_rent)}</strong></div><div class="price-line"><span>Service fee</span><strong>₱350</strong></div><div class="price-total">Total depends on stay length</div></div><button class="btn btn-primary btn-block" style="margin-top:15px">Reserve this place</button></form><p class="inline-note" style="text-align:center;margin:10px 0 0">No payment is charged before checkout.</p></aside></div>
      <div class="mobile-reserve"><div><strong>${peso(item.monthly_rent)} <small>/ month</small></strong><small>${item.availability.status==='Booked'?'Currently booked':'Available today'}</small></div><button class="btn btn-primary" data-action="scroll-reserve">Reserve</button></div>`;
  }
  async function openNotifications() {
    if(!state.user){authModal();return;}
    if(!state.features.notifications){toast('Notifications are unavailable with the current database setup.',true);return;}
    try {
      const data=await api('/notifications');
      const items=data.items||[], unread=Number(data.unread_count||0);
      const rows=items.length?items.map(n=>`<button type="button" class="notification-row ${n.is_read?"":"unread"}" data-action="notification-read" data-id="${esc(n.id)}" data-url="${esc((n.action_url||"/").startsWith("/")&&!(n.action_url||"/").startsWith("//")?n.action_url:"/")}"><strong>${esc(n.title)}</strong><span>${esc(n.body||"")}</span><small>${new Date(n.created_at).toLocaleString("en-PH")}</small></button>`).join(""):'<div class="empty-state">You are all caught up.</div>';
      $("#modal-root").innerHTML=`<div class="modal-backdrop" data-action="modal-backdrop"><section class="modal-card notification-modal"><div class="modal-top"><div><div class="eyebrow">YOUR ACTIVITY</div><h2>Notifications ${unread?`(${unread})`:""}</h2></div><button class="modal-close" data-action="close-modal">×</button></div><div class="notification-list">${rows}</div><div class="table-actions"><button class="btn btn-outline btn-small" data-action="notifications-read-all" ${unread?"":"disabled"}>Mark all as read</button><a class="btn btn-quiet btn-small" href="/messages.html">Open messages</a></div></section></div>`;
      const badge=$("#notification-count");if(badge){badge.hidden=!unread;badge.textContent=unread>99?"99+":String(unread);}
    } catch(e){toast(e.message,true);}
  }
  function openReportForm(listingId) {
    if(!state.user){authModal();return;}
    if(!state.features.reports){toast("Reporting is unavailable with the current database setup.",true);return;}
    if(state.user.verification_status!=="Verified"&&state.user.role!=="admin"){toast("ID verification is required to submit a report.",true);return;}
    $("#modal-root").innerHTML=`<div class="modal-backdrop" data-action="modal-backdrop"><section class="modal-card elegant-modal"><div class="modal-top"><div><div class="eyebrow">HELP KEEP BOARDz TRUSTED</div><h2>Report this listing</h2></div><button class="modal-close" data-action="close-modal">×</button></div><p class="muted">Reports are reviewed privately by the BOARDz moderation team.</p><form data-form="report-listing" data-listing="${esc(listingId)}"><div class="form-group"><label class="form-label">Reason</label><select class="form-control" name="reason" required><option value="">Choose a reason</option>${["Suspicious or scam","Misleading information","Incorrect price or availability","Inappropriate content","Harassment or unsafe behavior","Other"].map(x=>`<option>${esc(x)}</option>`).join("")}</select></div><div class="form-group"><label class="form-label">Additional details (optional)</label><textarea class="form-control" name="details" rows="4" maxlength="1000"></textarea></div><button class="btn btn-primary btn-block">Submit report</button></form></section></div>`;
  }
  function authModal() {
    $('#modal-root').innerHTML=`<div class="modal-backdrop" data-action="modal-backdrop"><div class="modal-card"><div class="modal-top"><h2>Welcome to BOARDz</h2><button class="modal-close" data-action="close-modal">×</button></div><p class="muted">Log in to save places, manage trips, and contact verified hosts.</p><form data-form="login-modal" class="auth-form"><div class="form-group"><label class="form-label">Email</label><input class="form-control" type="email" name="email" required autocomplete="email"></div><div class="form-group"><label class="form-label">Password</label><input class="form-control" type="password" name="password" required autocomplete="current-password"></div><button class="btn btn-primary btn-block">Log in</button></form><p class="auth-switch">New to BOARDz? <a href="/auth.html?mode=register">Create an account</a></p></div></div>`;
  }
  function renderAuth() {
    const register=params.get('mode')==='register';
    const passwordField=(id,label,autocomplete)=>`<div class="form-group"><label class="form-label" for="${id}">${label}</label><div class="password-field"><input class="form-control" id="${id}" name="password" type="password" required minlength="10" autocomplete="${autocomplete}" ${register?'pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9]).{10,}" title="Use at least 10 characters with uppercase, lowercase, and a number."':''}><button class="password-toggle" type="button" data-action="toggle-password" data-target="${id}" aria-label="Show password">Show</button></div></div>`;
    $('#app').innerHTML=`<div class="auth-layout"><aside class="auth-aside"><div class="eyebrow">WELCOME TO BOARDz</div><h1>${register?'A better place to start your next stay.':'Come back to a place that feels right.'}</h1><p>Find trusted rooms and homes around Davao City with transparent monthly pricing and clear reservation records.</p><div style="margin-top:22px;color:#d7eae6;font-size:12px">✓ ID-verified hosts &nbsp; ✓ Secure reservations &nbsp; ✓ Printable receipts</div></aside><section class="auth-form-side"><div class="auth-form"><h2>${register?'Create your account':'Log in to BOARDz'}</h2><p>${register?'Create your account and submit your identity documents. An administrator will review your ID before you can book or host.':'Access your saved places, trips, and messages.'}</p>
      ${register?`<form data-form="register" enctype="multipart/form-data"><div class="form-grid"><div class="form-group full"><label class="form-label">Full name</label><input class="form-control" name="full_name" required maxlength="120" autocomplete="name" placeholder="Juan Dela Cruz"></div><div class="form-group"><label class="form-label">Email address</label><input class="form-control" id="registration-email" type="email" name="email" required autocomplete="email"></div><div class="form-group"><label class="form-label">PH mobile number</label><input class="form-control" name="phone" required pattern="09[0-9]{9}" placeholder="09XXXXXXXXX"></div>${passwordField('register-password','Password','new-password')}<div class="form-group"><label class="form-label">Account type</label><select class="form-control" name="account_type"><option value="renter">Renter</option><option value="host">Host</option></select></div><div class="form-group"><label class="form-label">Government ID type</label><select class="form-control" name="id_type" required>${['PhilSys',"Driver's License",'Passport','UMID','SSS',"Voter's",'PRC'].map(x=>`<option>${esc(x)}</option>`).join('')}</select></div><div class="form-group"><label class="form-label">ID number</label><input class="form-control" name="id_number" required maxlength="80"></div><div class="form-group"><label class="form-label">ID photo (JPG/PNG, max 3 MB)</label><input class="form-control" type="file" name="id_photo" required accept="image/jpeg,image/png"></div><div class="form-group full"><label class="form-label">Selfie holding your ID (JPG/PNG, max 3 MB)</label><input class="form-control" type="file" name="selfie_photo" required accept="image/jpeg,image/png"><div class="form-help">Your ID photo and selfie are uploaded securely to a private bucket for administrator review.</div></div></div><label class="inline-note"><input type="checkbox" required> I confirm these details are accurate and consent to identity verification.</label><button id="register-submit" class="btn btn-primary btn-block" style="margin-top:16px">Create account</button></form><div class="otp-note" style="margin-top:12px">Your password is securely hashed. No email code is required. Your account is created after the ID photo and selfie upload successfully, and remains pending administrator ID review.</div>`:`<form data-form="login"><div class="form-group"><label class="form-label">Email address</label><input class="form-control" name="email" type="email" required autocomplete="email"></div>${passwordField('login-password','Password','current-password')}<button class="btn btn-primary btn-block">Log in</button></form>`}
      <div class="auth-switch">${register?'Already have an account?':'New to BOARDz?'} <a href="${register?'/auth.html':'/auth.html?mode=register'}">${register?'Log in':'Create an account'}</a></div></div></section></div>`;
  }
  function statusBadge(status) { const cls=String(status||'').toLowerCase().replaceAll(' ','-');return `<span class="status-badge ${esc(cls)}">${esc(status)}</span>`; }
  async function renderCheckout() {
    const reservationId=params.get('reservation');
    if(!reservationId){$('#app').innerHTML='<div class="container section"><div class="empty-state"><h3>No reservation selected</h3><a href="/explore.html" class="btn btn-primary">Explore places</a></div></div>';return;}
    const {items=[]}=await api('/reservations');
    const r=items.find(x=>x.id===reservationId);
    if(!r){$('#app').innerHTML='<div class="container section"><div class="empty-state"><h3>Reservation not found</h3><a href="/trips.html" class="btn btn-primary">View My Trips</a></div></div>';return;}
    const months=Number(r.months||1),total=Number(r.total_amount||0);
    const isConfirmed=r.status==='Confirmed',isWaiting=r.status==='On Hold',isCancelled=r.status==='Cancelled';
    const codPending=r.status==='Reserved'&&r.payment_status==='Pending'&&r.provider==='COD';
    let actionPanel='';
    if(isConfirmed){
      actionPanel=`<div class="verify-banner" style="background:var(--success-soft);border-color:#d4eadc;color:var(--success)"><strong>Your reservation is confirmed.</strong><span>Payment has been recorded. Keep your receipt for your move-in.</span></div>${r.receipt_id?`<a class="btn btn-primary" href="/receipt.html?id=${encodeURIComponent(r.receipt_id)}">View official receipt</a>`:''}<a class="btn btn-outline" style="margin-left:8px" href="/trips.html">Go to My Trips</a>`;
    } else if(isCancelled){
      actionPanel=`<div class="verify-banner"><strong>This reservation has been cancelled.</strong><span>The dates have been released. Any successful simulated payment was marked Refunded.</span></div><a class="btn btn-primary" href="/explore.html">Explore other places</a>`;
    } else if(isWaiting){
      actionPanel=`<div class="otp-note" id="hold-countdown"><strong>On Hold · Waiting for host acceptance</strong><br>Your dates are temporarily held. The host must accept this request before payment is available.<div>Expires ${r.expires_at?new Date(r.expires_at).toLocaleString('en-PH'):'within 24 hours'} <strong id="countdown-value"></strong></div></div><a class="btn btn-outline" href="/trips.html">View this request in My Trips</a>`;
    } else if(codPending){
      actionPanel=`<div class="otp-note"><strong>COD selected · Payment pending</strong><br>Your host will confirm the payment after collecting cash on move-in.</div>${r.receipt_id?`<a class="btn btn-primary" href="/receipt.html?id=${encodeURIComponent(r.receipt_id)}">View COD receipt</a>`:''}<a class="btn btn-outline" style="margin-left:8px" href="/trips.html">Go to My Trips</a>`;
    } else {
      actionPanel=`${r.payment_status==='Failed'?'<div class="verify-banner"><strong>Previous payment attempt failed.</strong><span>You can try another simulated payment method.</span></div>':''}<div class="otp-note">The host accepted your request. Complete payment to confirm the reservation.</div>
      <form data-form="payment" data-reservation="${esc(r.id)}"><div class="form-group"><label class="form-label">Payment method</label><select class="form-control" name="payment_method" id="payment-method"><option value="Online">Online payment (simulated)</option><option value="COD">Cash on arrival / move-in (COD)</option></select></div><div id="online-fields"><div class="form-group"><label class="form-label">Payment provider</label><select class="form-control" name="provider"><option>GCash</option><option>Maya</option><option>PayPal</option></select></div><div class="form-group"><label class="form-label">Mobile number (GCash / Maya)</label><input class="form-control" name="mobile" placeholder="09XXXXXXXXX" pattern="09[0-9]{9}"></div><div class="form-group"><label class="form-label">Demo OTP</label><input class="form-control" name="otp" inputmode="numeric" maxlength="6" placeholder="123456" value="123456"></div><div class="otp-note">Sandbox simulation only. Use OTP <strong>123456</strong> to simulate success. Any other value records a failed payment. No real money is charged.</div></div><div id="cod-fields" class="hidden"><div class="otp-note">Your reservation stays <strong>Reserved</strong>. Pay the host on move-in. A receipt is created now and updated to PAID after the host confirms collection.</div></div><button class="btn btn-primary btn-block" style="margin-top:17px">Confirm payment choice</button></form>`;
    }
    $('#app').innerHTML=`<div class="container"><div class="page-heading"><div class="eyebrow" style="color:var(--teal)">SECURE CHECKOUT</div><h1>${isConfirmed?'Reservation confirmed':isCancelled?'Reservation cancelled':'Complete your reservation'}</h1><p>${isWaiting?'Your dates are temporarily held while the host reviews your request.':r.status==='Reserved'?'The host accepted your request. Choose a payment method to complete confirmation.':'Review your reservation status and payment details.'}</p></div><div class="stepper"><div class="step done"><span>✓</span>Your details</div><div class="step-line"></div><div class="step ${isConfirmed?'done':isCancelled?'':'active'}"><span>${isConfirmed?'✓':'2'}</span>Payment</div><div class="step-line"></div><div class="step ${isConfirmed?'active':''}"><span>3</span>Confirmation</div></div>
      <div class="checkout-layout"><section><div class="panel"><h2>${isConfirmed?'Payment complete':isCancelled?'Reservation closed':isWaiting?'Waiting for host':'Payment'}</h2><p class="muted">${esc(r.listing_title)} · ${fmtDate(r.start_date)} – ${fmtDate(r.end_date)}</p>${actionPanel}</div></section>
      <aside class="summary-card"><h3>Price summary</h3><div class="inline-note">Reservation ${esc(r.id)}</div><h4 style="color:var(--navy);margin:10px 0">${esc(r.listing_title)}</h4><div class="price-line"><span>${peso(r.monthly_rent)} × ${months} month(s)</span><strong>${peso(Number(r.monthly_rent)*months)}</strong></div><div class="price-line"><span>Service fee</span><strong>${peso(r.service_fee)}</strong></div><div class="price-line"><span>Guests</span><strong>${r.guests}</strong></div><div class="price-line"><span>Dates</span><strong>${fmtDate(r.start_date)} – ${fmtDate(r.end_date)}</strong></div><div class="price-line"><span>Reservation status</span><strong>${esc(r.status)}</strong></div><div class="price-total">Total <span style="float:right">${peso(total)}</span></div></aside></div></div>`;
    if(isWaiting&&r.expires_at)startCountdown(r.expires_at);
  }
  function startCountdown(expiresAt) {
    if(state.timer)clearInterval(state.timer);
    const tick=()=>{const el=$('#countdown-value');if(!el)return;const left=Math.max(0,new Date(expiresAt).getTime()-Date.now());const h=Math.floor(left/3600000),m=Math.floor(left%3600000/60000),s=Math.floor(left%60000/1000);el.textContent=`· ${h}h ${m}m ${s}s remaining`;if(left===0)el.textContent='· expired';};tick();state.timer=setInterval(tick,1000);
  }
  async function renderTrips() {
    const {items=[]}=await api('/reservations');
    const now=today();
    const filtered=items.filter(r=>state.tripTab==='cancelled'?r.status==='Cancelled':state.tripTab==='upcoming'?r.status!=='Cancelled'&&r.end_date>=now:r.status!=='Cancelled'&&r.end_date<now);
    $('#app').innerHTML=`<div class="container"><div class="page-heading"><div class="eyebrow" style="color:var(--teal)">YOUR BOARDz ACCOUNT</div><h1>My Trips</h1><p>Keep track of your reservations, payments, and receipts.</p></div>${verifyBanner()}<div class="trip-tabs">${[['upcoming','Upcoming'],['past','Past'],['cancelled','Cancelled']].map(([key,label])=>`<button class="tab-btn ${state.tripTab===key?'active':''}" data-action="trip-tab" data-tab="${key}">${label}</button>`).join('')}</div>
      ${filtered.length?filtered.map(r=>`<article class="trip-card"><img src="${esc(fallbackPhotos[0])}" alt="${esc(r.listing_title)}"><div><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">${statusBadge(r.status)} ${r.payment_status?statusBadge(r.payment_status):''}</div><h3>${esc(r.listing_title)}</h3><div class="trip-info">${esc(r.street)}, ${esc(r.barangay)}, Davao City</div><div class="trip-info">${fmtDate(r.start_date)} – ${fmtDate(r.end_date)} · ${r.months} month(s) · ${r.guests} guest(s)</div><div class="trip-info">${r.renter_id===state.user?.id?'Host: '+esc(r.host_name):'Renter: '+esc(r.renter_name)} · ${peso(r.total_amount)}</div></div><div class="trip-actions">${r.receipt_id?`<a class="btn btn-outline btn-small" href="/receipt.html?id=${encodeURIComponent(r.receipt_id)}">View receipt</a>`:''}${r.status!=='Cancelled'?`<button class="btn btn-danger btn-small" data-action="cancel-reservation" data-id="${esc(r.id)}">Cancel</button>`:''}${r.status==='Confirmed'&&r.end_date<now&&r.renter_id===state.user?.id?`<button class="btn btn-outline btn-small" data-action="review" data-id="${esc(r.id)}" data-listing="${esc(r.listing_id)}">Write review</button>`:''}${r.status==='On Hold'?'<span class="status-badge on-hold">Awaiting host acceptance</span>':''}${r.status==='Reserved'&&!(r.payment_method==='COD'&&r.payment_status==='Pending')?`<a class="btn btn-primary btn-small" href="/checkout.html?reservation=${encodeURIComponent(r.id)}">Continue payment</a>`:''}</div></article>`).join(''):'<div class="empty-state"><div class="empty-icon">▣</div><h3>No trips in this section</h3><p>Your reservations will appear here once you start booking a place.</p><a class="btn btn-primary" href="/explore.html">Explore places</a></div>'}</div>`;
  }
  async function renderSaved() {
    const {items=[]}=await api('/favorites');
    $('#app').innerHTML=`<div class="container"><div class="page-heading"><div class="eyebrow" style="color:var(--teal)">YOUR SHORTLIST</div><h1>Saved places</h1><p>Keep your favourite Davao rentals together while you compare.</p></div>${items.length?`<div class="listing-grid">${items.map(listingCard).join('')}</div>`:'<div class="empty-state"><div class="empty-icon">♡</div><h3>No saved places yet</h3><p>Tap the heart on any listing to keep it here.</p><a class="btn btn-primary" href="/explore.html">Explore rentals</a></div>'}</div>`;
  }
  async function renderMessages() {
    if(state.messagePoll){clearInterval(state.messagePoll);state.messagePoll=null;}
    if(!state.user){authModal();return;}
    const threadId=params.get('thread_id');
    if(threadId){
      const result=await api(`/messages?thread_id=${encodeURIComponent(threadId)}`);
      const thread=result.thread,items=result.items||[];
      await post('/messages/read',{thread_id:threadId});
      const me=state.user.id;
      const otherName=thread.participant_one_id===me?thread.participant_two_name:thread.participant_one_name;
      const title=thread.thread_type==='support'?'BOARDz Support':thread.listing_title;
      $('#app').innerHTML=`<div class="container messages-page"><div class="page-heading"><div class="eyebrow">PRIVATE MESSAGES</div><h1>${esc(title)}</h1><p>Keep your rental conversations and support requests in one place.</p></div><div class="conversation-layout elegant-conversation"><aside class="conversation-list"><a class="btn btn-quiet btn-small" href="/messages.html">← All messages</a><div class="conversation-list-label">Conversation with</div><strong>${esc(otherName||'BOARDz member')}</strong><p class="inline-note">${esc(thread.thread_type==='support'?'BOARDz support desk':thread.listing_title)}</p></aside><section class="conversation-pane"><div class="conversation-head"><div><strong>${esc(otherName||'BOARDz member')}</strong><span>${esc(title)}</span></div><span class="online-dot" aria-label="Conversation stored securely"></span></div><div class="conversation-thread" id="thread">${items.map(m=>`<div class="message-bubble ${m.from_user_id===me?'mine':''}"><strong>${esc(m.from_name)}</strong><p>${esc(m.body)}</p><div class="inline-note">${new Date(m.created_at).toLocaleString('en-PH')}</div></div>`).join('')||'<div class="empty-state compact-empty">Start the conversation with a clear message.</div>'}</div><form class="message-compose" data-form="message" data-thread="${esc(threadId)}"><textarea name="body" required maxlength="2000" rows="2" placeholder="Write a message…"></textarea><button class="btn btn-primary">Send message ↗</button></form></section></div></div>`;
      const box=$('#thread');if(box)box.scrollTop=box.scrollHeight;
      state.messageCount=items.length;
      // Refresh the open conversation every six seconds while its tab is visible.
      state.messagePoll=window.setInterval(async()=>{
        if(document.visibilityState!=='visible'||!$('#thread'))return;
        try{
          const latest=await api(`/messages?thread_id=${encodeURIComponent(threadId)}`);
          const threadBox=$('#thread');if(!threadBox)return;
          const atBottom=threadBox.scrollHeight-threadBox.scrollTop-threadBox.clientHeight<100;
          const latestItems=latest.items||[];
          if(latestItems.length!==state.messageCount){
            threadBox.innerHTML=latestItems.map(m=>`<div class="message-bubble ${m.from_user_id===me?'mine':''}"><strong>${esc(m.from_name)}</strong><p>${esc(m.body)}</p><div class="inline-note">${new Date(m.created_at).toLocaleString('en-PH')}</div></div>`).join('')||'<div class="empty-state compact-empty">Start the conversation with a clear message.</div>';
            state.messageCount=latestItems.length;
            if(atBottom)threadBox.scrollTop=threadBox.scrollHeight;
          }
          await post('/messages/read',{thread_id:threadId});
        }catch(error){console.warn('BOARDz message refresh failed:',error.message);}
      },6000);
      return;
    }
    const {items=[]}=await api('/messages');state.inbox=items;
    const canStart=state.user.role==='admin'||state.user.verification_status==='Verified';
    $('#app').innerHTML=`<div class="container messages-page"><div class="page-heading messages-heading"><div><div class="eyebrow">YOUR INBOX</div><h1>Messages</h1><p>Conversations with property hosts and BOARDz support.</p></div>${canStart?`<button class="btn btn-primary" data-action="${state.user.role==='admin'?'new-admin-support':'new-support'}">${state.user.role==='admin'?'+ New support conversation':'Contact BOARDz support'}</button>`:''}</div>${verifyBanner()}${items.length?`<div class="inbox-list">${items.map(t=>{const other=t.participant_one_id===state.user.id?t.participant_two_name:t.participant_two_id===state.user.id?t.participant_one_name:`${t.participant_one_name} · ${t.participant_two_name}`;return `<a class="inbox-row" href="/messages.html?thread_id=${encodeURIComponent(t.thread_id)}"><div class="inbox-avatar">${esc((other||'?').trim().charAt(0))}</div><div class="inbox-main"><div class="inbox-topline"><strong>${esc(other||'BOARDz member')}</strong><time>${t.message_created_at?new Date(t.message_created_at).toLocaleDateString('en-PH'):'New conversation'}</time></div><div class="inbox-context">${esc(t.listing_title||'BOARDz Support')}</div><p>${esc(t.body||'No messages yet. Open to write the first message.')}</p></div>${Number(t.unread_count)>0?`<span class="unread-count">${Number(t.unread_count)}</span>`:''}</a>`;}).join('')}</div>`:`<div class="empty-state elegant-empty"><div class="empty-icon">✉</div><h3>Your inbox is ready</h3><p>When you contact a host or BOARDz support, your conversations will appear here.</p>${canStart?`<button class="btn btn-primary" data-action="${state.user.role==='admin'?'new-admin-support':'new-support'}">Start a conversation</button>`:`<a class="btn btn-primary" href="/explore.html">Explore places</a>`}</div>`}</div>`;
    state.messagePoll=window.setInterval(()=>{if(document.visibilityState==='visible')renderMessages().catch(error=>console.warn('BOARDz inbox refresh failed:',error.message));},12000);
  }
  async function renderHost() {
    if(!state.user){authModal();return;}
    if(state.user.role!=='host'&&state.user.role!=='admin'){$('#app').innerHTML=`<div class="container section">${verifyBanner()}<div class="empty-state"><h3>Host access required</h3><p>Sign up as a host and complete ID verification before publishing or managing rental listings.</p><a class="btn btn-primary" href="/auth.html?mode=register">Create a host account</a></div></div>`;return;}
    if(state.user.verification_status!=='Verified'&&state.user.role!=='admin'){$('#app').innerHTML=`<div class="container section">${verifyBanner()}<div class="empty-state"><h3>Host tools unlock after verification</h3><p>Your ID submission is in the admin review queue. You can explore BOARDz while it is pending.</p></div></div>`;return;}
    const data=await api('/host/dashboard');const s=data.stats||{},rs=data.reservation_stats||{};
    $('#app').innerHTML=`<div class="container"><div class="page-heading"><div class="eyebrow" style="color:var(--teal)">HOST WORKSPACE</div><h1>Host dashboard</h1><p>Manage your properties, reservation requests, and move-in payments.</p></div>${verifyBanner()}<div class="dashboard-stats"><div class="stat-card"><span>Active listings</span><strong>${s.listing_count||0}</strong></div><div class="stat-card"><span>Monthly listed value</span><strong>${peso(s.monthly_value)}</strong></div><div class="stat-card"><span>On Hold</span><strong>${rs.on_hold||0}</strong></div><div class="stat-card"><span>Reserved / Confirmed</span><strong>${Number(rs.reserved||0)+Number(rs.confirmed||0)}</strong></div><div class="stat-card"><span>Listing views</span><strong>${Number(data.analytics?.listing_views||0).toLocaleString("en-PH")}</strong></div><div class="stat-card"><span>Inquiries</span><strong>${Number(data.analytics?.listing_inquiries||0).toLocaleString("en-PH")}</strong></div><div class="stat-card"><span>Paid total</span><strong>${peso(data.analytics?.paid_total||0)}</strong></div></div>
      <div class="section-head"><div><h2>Your listings</h2><p>Only you and authorized admins can manage these properties.</p></div><button class="btn btn-primary" data-action="new-listing">＋ Add a place</button></div>
      ${data.listings.length?`<div class="host-listings-grid">${data.listings.map(l=>`<article class="host-listing-manage"><div class="host-listing-photo">${l.cover_url?`<img src="${esc(l.cover_url)}" alt="${esc(l.title)}">`:'<div class="host-photo-placeholder">BOARDz</div>'}</div><div class="host-listing-copy"><div class="card-meta"><span>${esc(l.property_type)} · ${esc(l.barangay)}</span>${l.status==='Draft'?'<span class="status-badge pending">Draft</span>':'<span class="status-badge confirmed">Published</span>'}</div><h3>${esc(l.title)}</h3><p>${peso(l.monthly_rent)} / month · ${Number(l.photo_count||0)} photo(s)</p><div class="table-actions"><button class="btn btn-outline btn-small" data-action="manage-listing-photos" data-id="${esc(l.id)}">Manage photos</button>${l.status==='Published'?`<a class="btn btn-quiet btn-small" href="/listing.html?id=${encodeURIComponent(l.id)}">View place</a>`:''}</div></div></article>`).join('')}</div>`:'<div class="empty-state"><h3>No listings yet</h3><p>Publish your first Davao City rental to get started.</p><button class="btn btn-primary" data-action="new-listing">Add your first listing</button></div>'}
      <section class="section"><div class="section-head"><div><h2>Reservation requests</h2><p>Accept holds, cancel when necessary, and confirm COD payments.</p></div></div>${data.reservations.length?`<div class="data-table-wrap"><table class="data-table"><thead><tr><th>Listing / renter</th><th>Dates</th><th>Total</th><th>Status</th><th>Actions</th></tr></thead><tbody>${data.reservations.map(r=>`<tr><td><strong>${esc(r.listing_title)}</strong><br>${esc(r.renter_name)}</td><td>${fmtDate(r.start_date)} – ${fmtDate(r.end_date)}</td><td>${peso(r.total_amount)}</td><td>${statusBadge(r.status)}</td><td><div class="table-actions">${r.status==='On Hold'?`<button class="btn btn-primary btn-small" data-action="accept-reservation" data-id="${esc(r.id)}">Accept</button>`:''}${r.status==='Reserved'&&r.payment_method==='COD'?`<button class="btn btn-primary btn-small" data-action="cod-paid" data-id="${esc(r.id)}">Mark COD paid</button>`:''}${r.status!=='Cancelled'?`<button class="btn btn-danger btn-small" data-action="cancel-reservation" data-id="${esc(r.id)}">Cancel</button>`:''}<button class="btn btn-outline btn-small" data-action="start-listing-chat" data-listing="${esc(r.listing_id)}" data-recipient="${esc(r.renter_id)}">Message renter</button></div></td></tr>`).join('')}</tbody></table></div>`:'<div class="empty-state">No reservation requests yet.</div>'}</section></div>`;
  }
  async function renderAdmin() {
    if(state.user?.role!=='admin'){$('#app').innerHTML='<div class="container section"><div class="empty-state"><h3>Admin access required</h3><p>Sign in with the configured administrator account.</p><a class="btn btn-primary" href="/auth.html">Admin login</a></div></div>';return;}
    const {stats}=await api('/admin/stats');
    let body='';
    if(state.adminTab==='overview') body=`<div class="panel"><h2>Platform overview</h2><p class="muted">BOARDz reservations, verification, and simulated payment activity.</p><div class="inline-note">Use the admin tabs to review ID uploads and inspect the relational transaction records.</div></div>`;
    if(state.adminTab==='verifications') {const verificationData=await api(`/admin/verifications?page=${state.verificationPage}`);const items=verificationData.items||[];body=(items.map(v=>`<article class="verification-card"><div><div style="display:flex;gap:9px;align-items:center;flex-wrap:wrap">${statusBadge(v.status)} <strong>${esc(v.full_name)}</strong></div><div class="inline-note">${esc(v.email)} · ${esc(v.phone)} · ${esc(v.role)}</div><p class="trip-info">${esc(v.id_type)} · ID number: ${esc(v.id_number)}</p><div class="verification-images">${v.id_photo_url?`<a target="_blank" rel="noopener" href="${esc(v.id_photo_url)}"><img src="${esc(v.id_photo_url)}" alt="Government ID photo"></a>`:'<span class="inline-note">ID image unavailable or no longer stored</span>'}${v.selfie_photo_url?`<a target="_blank" rel="noopener" href="${esc(v.selfie_photo_url)}"><img src="${esc(v.selfie_photo_url)}" alt="Selfie holding ID"></a>`:'<span class="inline-note">Selfie unavailable or no longer stored</span>'}</div></div><div><label class="form-label">Rejection reason (required when rejecting)</label><input class="form-control" id="reason-${esc(v.id)}" placeholder="Reason, if rejected"><div class="table-actions" style="margin-top:10px"><button class="btn btn-primary btn-small" data-action="verify-id" data-id="${esc(v.id)}" data-status="Verified">Approve ID</button><button class="btn btn-danger btn-small" data-action="verify-id" data-id="${esc(v.id)}" data-status="Rejected">Reject</button></div></div></article>`).join('')||'<div class="empty-state">No ID verification records.</div>')+(verificationData.pages>1?`<div class="pagination"><span>Page ${verificationData.page} of ${verificationData.pages} · ${verificationData.total} verification records</span><div><button class="btn btn-outline btn-small" data-action="verification-page" data-page="${verificationData.page-1}" ${verificationData.page<=1?'disabled':''}>Previous</button><button class="btn btn-outline btn-small" data-action="verification-page" data-page="${verificationData.page+1}" ${verificationData.page>=verificationData.pages?'disabled':''}>Next</button></div></div>`:'');}
    if(state.adminTab==='users'){const {items=[]}=await api('/admin/users');body=`<div class="data-table-wrap"><table class="data-table"><thead><tr><th>User</th><th>Contact</th><th>Role</th><th>Verification</th><th>Account</th></tr></thead><tbody>${items.map(u=>`<tr><td><strong>${esc(u.full_name)}</strong><br>${esc(u.id)}</td><td>${esc(u.email)}<br>${esc(u.phone)}</td><td><select class="field" data-change="user-role" data-id="${esc(u.id)}">${['renter','host','admin'].map(role=>`<option ${u.role===role?'selected':''}>${role}</option>`).join('')}</select></td><td>${statusBadge(u.verification_status)}</td><td>${u.is_active?'Active':'Disabled'} <button class="btn btn-outline btn-small" data-action="toggle-user" data-id="${esc(u.id)}" data-active="${u.is_active?'1':'0'}">${u.is_active?'Disable':'Enable'}</button></td></tr>`).join('')}</tbody></table></div>`;}
    if(state.adminTab==='listings'){const {items=[]}=await api('/admin/listings');body=`<div class="data-table-wrap"><table class="data-table"><thead><tr><th>Property</th><th>Host</th><th>Monthly rent</th><th>Availability</th><th>Action</th></tr></thead><tbody>${items.map(l=>`<tr><td><strong>${esc(l.title)}</strong><br>${esc(l.barangay)} · ${esc(l.property_type)}</td><td>${esc(l.host_name)} ${l.host_verified?'✓':''}</td><td>${peso(l.monthly_rent)}</td><td>${esc(l.availability.status)}</td><td><a class="btn btn-outline btn-small" href="/listing.html?id=${encodeURIComponent(l.id)}">View</a><button class="btn btn-danger btn-small" data-action="archive-listing" data-id="${esc(l.id)}">Archive</button></td></tr>`).join('')}</tbody></table></div>`;}
    if(state.adminTab==='reservations'){const {items=[]}=await api('/admin/reservations');body=`<div class="inline-note">Admin overrides are audited. Activating a reservation that overlaps another active booking is rejected by the database exclusion constraint; status overrides do not simulate a payment.</div><div class="data-table-wrap"><table class="data-table"><thead><tr><th>Reservation</th><th>Renter / host</th><th>Dates</th><th>Payment</th><th>Status</th><th>Actions</th></tr></thead><tbody>${items.map(r=>`<tr><td><strong>${esc(r.listing_title)}</strong><br>${esc(r.id)}</td><td>${esc(r.renter_name)}<br>${esc(r.host_name)}</td><td>${fmtDate(r.start_date)} – ${fmtDate(r.end_date)}</td><td>${esc(r.payment_status||'—')} · ${esc(r.provider||'—')}</td><td>${statusBadge(r.status)}</td><td><div class="table-actions">${r.status==='On Hold'?`<button class="btn btn-primary btn-small" data-action="accept-reservation" data-id="${esc(r.id)}">Accept</button>`:''}<select class="field" id="admin-status-${esc(r.id)}" aria-label="Override reservation status">${['Confirmed','Reserved','On Hold','Cancelled'].map(s=>`<option value="${s}" ${s===r.status?'selected':''}>${s}</option>`).join('')}</select><button class="btn btn-outline btn-small" data-action="admin-override-reservation" data-id="${esc(r.id)}">Override</button></div></td></tr>`).join('')}</tbody></table></div>`;}
    if(state.adminTab==='payments'){const {items=[]}=await api('/admin/payments');body=`<div class="data-table-wrap"><table class="data-table"><thead><tr><th>Reference</th><th>Renter</th><th>Listing</th><th>Provider</th><th>Amount</th><th>Status</th></tr></thead><tbody>${items.map(p=>`<tr><td>${esc(p.reference_number)}</td><td>${esc(p.renter_name)}</td><td>${esc(p.listing_title)}</td><td>${esc(p.provider)}</td><td>${peso(p.amount)}</td><td>${statusBadge(p.status)}</td></tr>`).join('')}</tbody></table></div>`;}
    if(state.adminTab==='messages'){const {items=[]}=await api('/messages');body=`<div class="section-head"><div><h2>Support inbox</h2><p>Private support conversations between the administrator and verified renters or hosts.</p></div><div class="table-actions"><button class="btn btn-outline btn-small" data-action="admin-refresh-messages">Refresh inbox</button><button class="btn btn-primary" data-action="new-admin-support">＋ New support conversation</button></div></div>${items.length?`<div class="inbox-list admin-inbox">${items.map(t=>{const other=t.participant_one_id===state.user.id?t.participant_two_name:t.participant_one_name;return `<a class="inbox-row" href="/messages.html?thread_id=${encodeURIComponent(t.thread_id)}"><div class="inbox-avatar">${esc((other||'?').charAt(0))}</div><div class="inbox-main"><div class="inbox-topline"><strong>${esc(other)}</strong><time>${t.message_created_at?new Date(t.message_created_at).toLocaleString('en-PH'):'New'}</time></div><div class="inbox-context">BOARDz Support</div><p>${esc(t.body||'No messages yet')}</p></div>${Number(t.unread_count)>0?`<span class="unread-count">${Number(t.unread_count)}</span>`:''}</a>`;}).join('')}</div>`:'<div class="empty-state"><h3>No support conversations yet</h3><p>Start a support conversation with a renter or host.</p></div>'}`;}
    if(state.adminTab==='reports'){const data=await api('/admin/reports');const items=data.items||[];body='<div class="section-head"><div><h2>Member reports</h2><p>Review suspicious listings and member conduct reports.</p></div></div>'+(items.length?'<div class="report-list">'+items.map(r=>'<article class="report-card"><div class="report-card-head"><strong>'+esc(r.target_type==='listing'?r.listing_title:(r.target_user_name||'Member report'))+'</strong>'+statusBadge(r.status)+'</div><p class="muted">'+esc(r.reason)+' · Reported by '+esc(r.reporter_name)+' · '+fmtDate(r.created_at)+'</p><p>'+esc(r.details||'No additional details supplied.')+'</p><label class="form-label" for="report-note-'+esc(r.id)+'">Admin note</label><textarea class="form-control" id="report-note-'+esc(r.id)+'" rows="2" maxlength="1000">'+esc(r.admin_note||'')+'</textarea><div class="table-actions"><select class="form-control report-status" id="report-status-'+esc(r.id)+'"><option '+(r.status==='Open'?'selected':'')+'>Open</option><option '+(r.status==='Under Review'?'selected':'')+'>Under Review</option><option '+(r.status==='Resolved'?'selected':'')+'>Resolved</option><option '+(r.status==='Dismissed'?'selected':'')+'>Dismissed</option></select><button class="btn btn-primary btn-small" data-action="save-report" data-id="'+esc(r.id)+'">Save review</button>'+(r.target_type==='listing'&&r.target_listing_id?'<a class="btn btn-outline btn-small" href="/listing.html?id='+encodeURIComponent(r.target_listing_id)+'">View listing</a>':'')+'</div></article>').join('')+'</div>':'<div class="empty-state">No reports have been submitted.</div>');}
    if(state.adminTab==='concurrency') body=`<div class="panel"><h2>Reservation lock demonstration</h2><p class="muted">This fires two simultaneous requests for the same listing and dates. The listing row lock serializes the requests; the PostgreSQL exclusion constraint independently rejects the overlap.</p><form data-form="double-book"><div class="form-grid"><div class="form-group"><label class="form-label">Published listing</label><select class="form-control" name="listing_id" id="test-listing"></select></div><div class="form-group"><label class="form-label">Check-in</label><input class="form-control" type="date" name="start_date" required value="${addDays(500)}"></div><div class="form-group"><label class="form-label">Check-out</label><input class="form-control" type="date" name="end_date" required value="${addDays(530)}"></div></div><button class="btn btn-primary" style="margin-top:14px">Run two-session double-book test</button></form><div id="double-book-result" class="inline-note" style="margin-top:15px"></div><div class="otp-note">The single successful test reservation is inserted as On Hold and blocks these dates for 24 hours. Cancel that test reservation from the Reservations tab after your demonstration.</div></div>`;
    if(state.adminTab==='stack-check') body=`<div class="panel"><h2>Vercel / Supabase stack verification</h2><p class="muted">This admin-only probe stores a marker in the database-backed PHP session, opens and rolls back a PostgreSQL transaction with <code>SELECT … FOR UPDATE</code>, and uploads one private test image to Supabase Storage.</p><form data-form="stack-check" enctype="multipart/form-data"><div class="form-group"><label class="form-label">Test image (JPG/PNG, up to 3 MB)</label><input class="form-control" type="file" name="probe_photo" accept="image/jpeg,image/png" required></div><button class="btn btn-primary" style="margin-top:14px">Run stack check</button></form><div id="stack-check-result" class="inline-note" style="margin-top:16px"></div></div>`;
    $('#app').innerHTML=`<div class="container"><div class="page-heading"><div class="eyebrow" style="color:var(--teal)">SYSTEM MANAGEMENT</div><h1>Admin dashboard</h1><p>Manage users, identity verification, rental listings, reservations, and payment records.</p></div><div class="dashboard-stats"><div class="stat-card"><span>Users</span><strong>${stats.users}</strong></div><div class="stat-card"><span>Published listings</span><strong>${stats.listings}</strong></div><div class="stat-card"><span>Reservations</span><strong>${stats.reservations}</strong></div><div class="stat-card"><span>Pending ID reviews</span><strong>${stats.pending_verifications}</strong></div><div class="stat-card"><span>On Hold</span><strong>${stats.on_hold}</strong></div><div class="stat-card"><span>Paid payments</span><strong>${stats.paid_payments}</strong></div><div class="stat-card"><span>Paid transaction value</span><strong>${peso(stats.paid_total)}</strong></div></div>
      <div class="admin-tabs">${[['overview','Overview'],['verifications','Verifications'],['users','Users'],['listings','Listings'],['reservations','Reservations'],['payments','Payments'],['messages','Messages'],...(state.features.reports?[['reports','Reports']]:[]),['concurrency','Double-book test'],['stack-check','Stack Check']].map(([key,label])=>`<button class="tab-btn ${state.adminTab===key?'active':''}" data-action="admin-tab" data-tab="${key}">${label}</button>`).join('')}</div>${body}</div>`;
    if(state.adminTab==='concurrency'){const {items=[]}=await api('/admin/listings');const select=$('#test-listing');select.innerHTML=items.map(l=>`<option value="${esc(l.id)}">${esc(l.title)} — ${peso(l.monthly_rent)}</option>`).join('');}
  }
  async function renderReceipt() {
    const id=params.get('id');if(!id){$('#app').innerHTML='<div class="container section"><div class="empty-state">Receipt ID is missing.</div></div>';return;}
    const {receipt:r}=await api(`/receipts/${encodeURIComponent(id)}`);
    $('#app').innerHTML=`<div class="container"><div class="receipt-paper"><div class="receipt-head"><div><div class="brand-word">BOARD<span>z</span></div><h1>Official booking receipt</h1><div class="inline-note">Davao City, Philippines</div></div><div style="text-align:right">${statusBadge(r.status)}<div class="inline-note" style="margin-top:7px">${fmtDate(r.issued_at)}</div></div></div><div class="receipt-row"><span>Receipt number</span><strong>${esc(r.receipt_number)}</strong></div><div class="receipt-row"><span>Reference code</span><strong>${esc(r.reference_code)}</strong></div><div class="receipt-row"><span>Reservation ID</span><strong>${esc(r.reservation_id)}</strong></div><div class="receipt-row"><span>Property</span><strong>${esc(r.listing_title)}</strong></div><div class="receipt-row"><span>Host</span><strong>${esc(r.host_name)}</strong></div><div class="receipt-row"><span>Renter</span><strong>${esc(r.renter_name)}</strong></div><div class="receipt-row"><span>Stay dates</span><strong>${fmtDate(r.start_date)} – ${fmtDate(r.end_date)}</strong></div><div class="receipt-row"><span>Payment method</span><strong>${esc(r.provider)} · ${esc(r.payment_method)}</strong></div><div class="receipt-row"><span>Payment reference</span><strong>${esc(r.payment_reference)}</strong></div><div class="receipt-row"><span>Issued</span><strong>${new Date(r.issued_at).toLocaleString('en-PH')}</strong></div><div class="receipt-total">Total: ${peso(r.amount)}</div><p class="muted" style="margin-top:18px">${r.payment_method==='COD'&&r.status!=='PAID'?'COD – to be paid on move-in. The receipt will show PAID after the host confirms collection.':r.status==='PAID'?'PAID · Simulated sandbox payment recorded.':'Payment is not yet complete.'}</p><div class="table-actions no-print" style="margin-top:25px"><button class="btn btn-primary" data-action="print">Print receipt</button><a class="btn btn-outline" href="/trips.html">Back to My Trips</a></div></div></div>`;
  }
  async function renderPage() {
    renderHeader();renderFooter();
    try {
      if(page==='home') await renderHome();
      else if(page==='explore') await renderExplore();
      else if(page==='listing') await renderListing();
      else if(page==='checkout') await renderCheckout();
      else if(page==='trips') await renderTrips();
      else if(page==='saved') await renderSaved();
      else if(page==='messages') await renderMessages();
      else if(page==='host') await renderHost();
      else if(page==='admin') await renderAdmin();
      else if(page==='auth') renderAuth();
      else if(page==='receipt') await renderReceipt();
      else await renderHome();
    } catch(error) {
      if(error.status===401 && ['trips','saved','messages','host'].includes(page)) { authModal();return; }
      loadingError(error.message || 'Unable to load data from the BOARDz API.');
    }
  }
  function navigateExplore(values={}) { const qs=new URLSearchParams();Object.entries(values).forEach(([k,v])=>{if(v!==''&&v!==undefined&&v!==null)qs.set(k,String(v));});location.href=`/explore.html${qs.toString()?`?${qs}`:''}`; }
  async function handleSubmit(form) {
    const kind=form.dataset.form;const fd=new FormData(form);
    if(kind==='search'){const values=Object.fromEntries(fd.entries());navigateExplore(values);return;}
    if(kind==='filters'){const values=Object.fromEntries(fd.entries());values.amenities=fd.getAll('amenities').join(',');values.verified_host=fd.has('verified_host')?'1':'';if(values.check_in&&!values.check_out)throw new Error('Choose a check-out date to filter availability.');if(values.check_out&&!values.check_in)throw new Error('Choose a check-in date to filter availability.');if(values.check_in&&values.check_out&&values.check_out<=values.check_in)throw new Error('Check-out must be after check-in.');navigateExplore({...values,page:1});return;}
    if(kind==='login'||kind==='login-modal'){
      const data=await post('/auth/login',{email:fd.get('email'),password:fd.get('password')});state.user=data.user;state.csrf=data.csrf||state.csrf;toast('Welcome back!');if(kind==='login-modal')$('#modal-root').innerHTML='';location.href='/explore.html';return;
    }
    if(kind==='register'){
      const idBytes=(fd.get('id_photo')?.size||0),selfieBytes=(fd.get('selfie_photo')?.size||0);
      if(idBytes>3*1024*1024||selfieBytes>3*1024*1024)throw new Error('Each ID image must be 3 MB or smaller.');
      if(!idBytes||!selfieBytes)throw new Error('Choose your government ID photo and selfie holding the ID.');
      if(idBytes+selfieBytes>3.5*1024*1024)throw new Error('The combined ID photo and selfie upload must be 3.5 MB or smaller to fit Vercel request limits.');
      const result=await api('/auth/register',{method:'POST',body:fd});
      state.user=result.user;state.csrf=result.csrf||state.csrf;toast(result.message);location.href='/trips.html';return;
    }
    if(kind==='reserve'){
      if(!state.user){authModal();return;}
      if(state.user.verification_status!=='Verified'&&state.user.role!=='admin'){toast('Your ID verification must be approved before you can reserve.',true);return;}
      const result=await post('/reservations',{listing_id:state.listing.id,start_date:fd.get('start_date'),end_date:fd.get('end_date'),guests:Number(fd.get('guests'))});location.href=`/checkout.html?reservation=${encodeURIComponent(result.reservation.id)}`;return;
    }
    if(kind==='payment'){
      const body=Object.fromEntries(fd.entries());const result=await post(`/payments/${encodeURIComponent(form.dataset.reservation)}`,body);
      if(body.payment_method==='COD') {toast(result.message);location.href=`/receipt.html?id=${encodeURIComponent(result.receipt_id)}`;}
      else if(result.payment_status==='Paid'){toast('Payment completed.');location.href=`/checkout.html?reservation=${encodeURIComponent(form.dataset.reservation)}&payment_status=success`;}
      else {toast(result.message||'Payment failed. You can retry.',true);}
      return;
    }
    if(kind==='message'){
      await post('/messages',{thread_id:form.dataset.thread,body:fd.get('body')});toast('Message sent.');await renderMessages();return;
    }
    if(kind==='admin-support-start'){
      const recipient=fd.get('recipient_id');if(!recipient)throw new Error('Choose a renter or host.');
      const r=await post('/messages/threads',{thread_type:'support',recipient_id:recipient,subject:fd.get('subject')||'BOARDz Support'});
      location.href=`/messages.html?thread_id=${encodeURIComponent(r.thread_id)}`;return;
    }
    if(kind==='host-listing'){
      const files=fd.getAll('photos[]').filter(f=>f instanceof File&&f.size>0);
      if(files.length<1||files.length>10)throw new Error('Choose between 1 and 10 property photos.');
      if(files.some(f=>f.size>3*1024*1024))throw new Error('Each property photo must be 3 MB or smaller.');
      const amenities=fd.getAll('amenities');
      const payload={title:fd.get('title'),property_type:fd.get('property_type'),monthly_rent:Number(fd.get('monthly_rent')),street:fd.get('street'),barangay:fd.get('barangay'),max_guests:Number(fd.get('max_guests')),bedrooms:Number(fd.get('bedrooms')),bathrooms:Number(fd.get('bathrooms')||1),description:fd.get('description'),amenities};
      const created=await post('/listings',payload);const progress=$('#photo-upload-progress');
      for(let i=0;i<files.length;i++){if(progress)progress.textContent=`Uploading property photo ${i+1} of ${files.length}…`;const one=new FormData();one.append('photo',files[i]);await api(`/listings/${encodeURIComponent(created.id)}/photos`,{method:'POST',body:one});}
      await post(`/listings/${encodeURIComponent(created.id)}/publish`,{});toast('Your place and photos have been published.');$('#modal-root').innerHTML='';await renderHost();return;
    }
    if(kind==='listing-photo-manager'){
      const listingId=form.dataset.listing;const files=fd.getAll('photos[]').filter(f=>f instanceof File&&f.size>0);
      if(!files.length)throw new Error('Choose at least one photo to upload.');if(files.length>10)throw new Error('Choose no more than 10 photos at a time.');if(files.some(f=>f.size>3*1024*1024))throw new Error('Each photo must be 3 MB or smaller.');
      const listingData=await api(`/listings/${encodeURIComponent(listingId)}?manage=1`);const current=(listingData.item.photos||[]).length;if(current+files.length>10)throw new Error(`This listing has ${current} photo(s). You can add ${10-current} more.`);
      const progress=$('#photo-manager-progress');for(let i=0;i<files.length;i++){if(progress)progress.textContent=`Uploading ${i+1} of ${files.length}…`;const one=new FormData();one.append('photo',files[i]);await api(`/listings/${encodeURIComponent(listingId)}/photos`,{method:'POST',body:one});}
      const latest=await api(`/listings/${encodeURIComponent(listingId)}?manage=1`);if(latest.item.status==='Draft'&&(latest.item.photos||[]).length>0)await post(`/listings/${encodeURIComponent(listingId)}/publish`,{});
      toast('Property photos updated.');await renderHost();$('#modal-root').innerHTML='';return;
    }
    if(kind==='report-listing'){await post('/reports',{target_type:'listing',listing_id:form.dataset.listing,reason:fd.get('reason'),details:fd.get('details')});toast('Report sent to BOARDz moderation.');$('#modal-root').innerHTML='';return;}
    if(kind==='review'){
      await post('/reviews',{reservation_id:form.dataset.reservation,rating:Number(fd.get('rating')),title:fd.get('title'),body:fd.get('body')});toast('Review submitted.');$('#modal-root').innerHTML='';return;
    }
    if(kind==='stack-check'){
      const file=fd.get('probe_photo');if(!file||file.size<1||file.size>3*1024*1024)throw new Error('Choose one JPG/PNG image up to 3 MB.');
      if(state.csrf)fd.append('csrf',state.csrf);
      const box=$('#stack-check-result');box.textContent='Running database session, row-lock rollback, and private Storage checks…';
      const result=await api('/admin/stack-check',{method:'POST',body:fd});
      const check=await api('/admin/stack-check');
      const persisted=check.session_row_exists&&check.session_marker===result.session_marker;
      box.innerHTML=`<strong>${persisted?'Session persistence PASS':'Session persistence CHECK'}.</strong><br>DB session row: ${check.session_row_exists?'yes':'no'} · Session user: ${esc(check.session_user_id||'—')} · Marker matches: ${persisted?'yes':'no'}<br>Row lock: ${esc(result.row_lock)} on ${esc(result.listing_id)} · Transaction rolled back.<br>Private Storage object: ${esc(result.private_upload_path)}<br><a class="text-link" target="_blank" rel="noopener" href="${esc(result.private_signed_url)}">Open 5-minute signed test image</a>`;
      return;
    }
    if(kind==='double-book'){
      const body={listing_id:fd.get('listing_id'),start_date:fd.get('start_date'),end_date:fd.get('end_date')};const box=$('#double-book-result');box.textContent='Sending two overlapping requests…';
      const results=await Promise.all([1,2].map(async n=>{try{const r=await post('/admin/double-book-test',body);return {n,ok:true,data:r};}catch(e){return {n,ok:false,message:e.message,status:e.status};}}));
      const successes=results.filter(r=>r.ok).length;box.innerHTML=`<strong>${successes===1?'PASS':'CHECK RESULT'}:</strong> ${successes} request(s) succeeded; ${results.length-successes} request(s) were rejected. ${results.map(r=>`Request ${r.n}: ${r.ok?'created '+esc(r.data.reservation_id):'rejected — '+esc(r.message)}`).join(' · ')}`;return;
    }
  }
  function openListingForm() {
    api('/amenities').then(({items=[]})=>{
      $('#modal-root').innerHTML=`<div class="modal-backdrop" data-action="modal-backdrop"><div class="modal-card elegant-modal"><div class="modal-top"><div><div class="eyebrow">HOST WORKSPACE</div><h2>Add a place</h2></div><button class="modal-close" data-action="close-modal">×</button></div><p class="muted">Share clear, accurate details about your Davao City rental.</p><form data-form="host-listing"><div class="form-grid"><div class="form-group full"><label class="form-label">Listing title</label><input class="form-control" name="title" required minlength="8" maxlength="150" placeholder="e.g. Bright studio near Abreeza"></div><div class="form-group"><label class="form-label">Property type</label><select class="form-control" name="property_type">${types.map(t=>`<option>${esc(t)}</option>`).join('')}</select></div><div class="form-group"><label class="form-label">Monthly rent (₱)</label><input class="form-control" type="number" name="monthly_rent" min="500" step="100" required></div><div class="form-group"><label class="form-label">Street</label><input class="form-control" name="street" required></div><div class="form-group"><label class="form-label">Barangay</label><select class="form-control" name="barangay">${barangays.map(b=>`<option>${esc(b)}</option>`).join('')}</select></div><div class="form-group"><label class="form-label">Max guests</label><input class="form-control" type="number" name="max_guests" value="1" min="1" max="30"></div><div class="form-group"><label class="form-label">Bedrooms</label><input class="form-control" type="number" name="bedrooms" value="1" min="0" max="20"></div><div class="form-group full"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="4" minlength="20" required placeholder="Describe the room, access, surroundings, and house rules."></textarea></div><div class="form-group full"><label class="form-label">Property photos <span class="muted">(1–10 images · JPG/PNG · 3 MB each)</span></label><div class="photo-dropzone"><input class="form-control" type="file" name="photos[]" accept="image/jpeg,image/png" multiple required data-change="photo-select"><p class="inline-note">Choose several images at once. Each image uploads separately to keep requests small.</p><div id="new-photo-previews" class="photo-preview-grid"></div></div></div><div class="form-group full"><label class="form-label">Amenities</label><div class="amenity-grid">${items.slice(0,40).map(a=>`<label class="amenity-item"><input type="checkbox" name="amenities" value="${esc(a.id)}"> ${esc(a.name)}</label>`).join('')}</div></div></div><div id="photo-upload-progress" class="upload-progress" aria-live="polite"></div><button class="btn btn-primary btn-block" style="margin-top:18px">Save and publish place</button></form></div></div>`;
    }).catch(e=>toast(e.message,true));
  }
  async function openListingPhotoManager(id) {
    const {item}=await api(`/listings/${encodeURIComponent(id)}?manage=1`);
    const photos=item.photos||[];
    $('#modal-root').innerHTML=`<div class="modal-backdrop" data-action="modal-backdrop"><div class="modal-card elegant-modal"><div class="modal-top"><div><div class="eyebrow">PHOTO MANAGER</div><h2>${esc(item.title)}</h2></div><button class="modal-close" data-action="close-modal">×</button></div><p class="muted">${photos.length} of 10 photos uploaded. The first photo is used as the cover image.</p><div class="photo-preview-grid existing-photos">${photos.map((photo,i)=>`<div class="photo-preview"><img src="${esc(photo.url)}" alt="${esc(photo.alt||item.title)}"><span>${i===0?'Cover':`Photo ${i+1}`}</span><button type="button" data-action="remove-listing-photo" data-listing="${esc(id)}" data-id="${esc(photo.id)}" aria-label="Remove photo">×</button></div>`).join('')}</div><form data-form="listing-photo-manager" data-listing="${esc(id)}"><div class="form-group" style="margin-top:18px"><label class="form-label">Add more photos (${10-photos.length} remaining)</label><input class="form-control" type="file" name="photos[]" accept="image/jpeg,image/png" multiple data-max-files="${10-photos.length}" ${photos.length>=10?'disabled':''} data-change="photo-select"><div id="manager-photo-previews" class="photo-preview-grid"></div></div><div id="photo-manager-progress" class="upload-progress" aria-live="polite"></div><div class="modal-actions"><button class="btn btn-outline" type="button" data-action="close-modal">Done</button><button class="btn btn-primary" ${photos.length>=10?'disabled':''}>Upload selected photos</button></div></form></div></div>`;
  }
  function openAdminSupportForm() {
    api('/admin/users').then(({items=[]})=>{
      const people=items.filter(u=>u.is_active&&u.role!=='admin');
      $('#modal-root').innerHTML=`<div class="modal-backdrop" data-action="modal-backdrop"><div class="modal-card elegant-modal"><div class="modal-top"><div><div class="eyebrow">BOARDz SUPPORT</div><h2>Start a conversation</h2></div><button class="modal-close" data-action="close-modal">×</button></div><form data-form="admin-support-start"><div class="form-group"><label class="form-label">Renter or host</label><select class="form-control" name="recipient_id" required>${people.map(u=>`<option value="${esc(u.id)}">${esc(u.full_name)} — ${esc(u.role)} · ${esc(u.email)}</option>`).join('')}</select></div><div class="form-group"><label class="form-label">Subject</label><input class="form-control" name="subject" maxlength="120" placeholder="Account or booking assistance"></div><button class="btn btn-primary btn-block" ${people.length?'':'disabled'}>Continue to conversation</button></form>${people.length?'':'<p class="inline-note">No active renter or host accounts are available yet.</p>'}</div></div>`;
    }).catch(e=>toast(e.message,true));
  }
  function renderGalleryLightbox() {
    const photo=state.gallery[state.galleryIndex];if(!photo)return;
    $('#modal-root').innerHTML=`<div class="lightbox elegant-lightbox" data-action="lightbox-close"><button class="lightbox-close" data-action="close-modal">×</button>${state.gallery.length>1?`<button class="gallery-arrow previous" data-action="gallery-prev" aria-label="Previous photo">‹</button>`:''}<figure><img src="${esc(photo.url)}" alt="${esc(photo.alt||state.listing?.title||'Rental photo')}"><figcaption>${state.galleryIndex+1} / ${state.gallery.length} · ${esc(state.listing?.title||'BOARDz listing')}</figcaption></figure>${state.gallery.length>1?`<button class="gallery-arrow next" data-action="gallery-next" aria-label="Next photo">›</button>`:''}</div>`;
  }
  function openReviewForm(id) {
    $('#modal-root').innerHTML=`<div class="modal-backdrop"><div class="modal-card"><div class="modal-top"><h2>Share your stay</h2><button class="modal-close" data-action="close-modal">×</button></div><form data-form="review" data-reservation="${esc(id)}"><label class="form-label">Rating</label><select class="form-control" name="rating"><option value="5">5 — Excellent</option><option value="4">4 — Very good</option><option value="3">3 — Good</option><option value="2">2 — Fair</option><option value="1">1 — Poor</option></select><label class="form-label">Title</label><input class="form-control" name="title" maxlength="100"><label class="form-label">Your review</label><textarea class="form-control" name="body" rows="4" required minlength="5" maxlength="1500"></textarea><button class="btn btn-primary btn-block" style="margin-top:14px">Submit review</button></form></div></div>`;
  }
  async function clickAction(el,event) {
    const action=el.dataset.action,id=el.dataset.id;
    if(action==='retry'){await init();return;}
    if(action==='toggle-password'){const input=document.getElementById(el.dataset.target);if(input){const show=input.type==='password';input.type=show?'text':'password';el.textContent=show?'Hide':'Show';el.setAttribute('aria-label',show?'Hide password':'Show password');}return;}
    if(action==='mobile-menu'){state.mobileNav=!state.mobileNav;renderHeader();return;}
    if(action==='category'){const f=readExploreFilters();navigateExplore({...f,type:el.dataset.type==='all'?'all':el.dataset.type,page:1});return;}
    if(action==='toggle-availability'){const box=el.nextElementSibling;box.classList.toggle('open');el.setAttribute('aria-expanded',box.classList.contains('open')?'true':'false');el.querySelector('span').textContent=box.classList.contains('open')?'−':'＋';return;}
    if(action==='favorite'){
      if(!state.user){authModal();return;}
      try{const saved=el.classList.contains('saved')||el.textContent.includes('Saved');if(saved){await api(`/favorites/${encodeURIComponent(id)}`,{method:'DELETE'});toast('Removed from Saved.');}else{await post(`/favorites/${encodeURIComponent(id)}`,{});toast('Saved to your places.');}if(page==='saved')await renderSaved();else if(page==='listing') {state.listing.is_favorite=!saved;el.classList.toggle('saved',!saved);el.textContent=!saved?'♥ Saved':'♡ Save';} else {el.classList.toggle('saved',!saved);el.textContent=!saved?'♥':'♡';}}catch(e){toast(e.message,true);}return;
    }
    if(action==='notifications-open'){await openNotifications();return;}
    if(action==='notification-read'){try{await post(`/notifications/${encodeURIComponent(id)}/read`,{});location.href=el.dataset.url||'/';}catch(e){toast(e.message,true);}return;}
    if(action==='notifications-read-all'){try{await post('/notifications/read-all',{});await openNotifications();}catch(e){toast(e.message,true);}return;}
    if(action==='report-listing'){openReportForm(id);return;}
    if(action==='save-report'){const reportStatus=$(`#report-status-${CSS.escape(id)}`)?.value||'Open';const admin_note=$(`#report-note-${CSS.escape(id)}`)?.value||'';try{await patch(`/admin/reports/${encodeURIComponent(id)}`,{status:reportStatus,admin_note});toast('Report review saved.');await renderAdmin();}catch(e){toast(e.message,true);}return;}
    if(action==='auth-open'){authModal();return;}
    if(action==='close-modal'){$('#modal-root').innerHTML='';return;}
    if(action==='modal-backdrop'&&event.target===el){$('#modal-root').innerHTML='';return;}
    if(action==='logout'){try{await post('/auth/logout',{});}catch{}state.user=null;location.href='/';return;}
    if(action==='filter-open'){$('#filter-panel')?.classList.add('mobile-open');$('.filter-backdrop')?.classList.add('visible');document.body.classList.add('filter-lock');return;}
    if(action==='filter-close'){$('#filter-panel')?.classList.remove('mobile-open');$('.filter-backdrop')?.classList.remove('visible');document.body.classList.remove('filter-lock');return;}
    if(action==='clear-filters'){navigateExplore({});return;}
    if(action==='remove-filter'){
      const f=readExploreFilters(),key=el.dataset.filter,value=el.dataset.value;
      if(key==='amenities')f.amenities=f.amenities.split(',').filter(x=>x!==value).join(',');
      else if(key==='price'){f.min_price=0;f.max_price=25000;}
      else if(key==='dates'){f.check_in='';f.check_out='';}
      else if(key==='verified_host')f.verified_host='';
      else if(key==='rating')f.rating=0;
      else if(key==='guests')f.guests=1;
      else if(key==='q')f.q='';
      else f[key]=key==='type'?'all':'all';
      navigateExplore({...f,page:1});return;
    }
    if(action==='quick-filter'){
      const f={...readExploreFilters(),page:1};
      if(el.dataset.quick==='budget'){f.min_price=0;f.max_price=5000;f.type='all';}
      if(el.dataset.quick==='verified'){f.verified_host='1';}
      if(el.dataset.quick==='students'){f.q='USEP';f.max_price=8000;f.type='all';}
      if(el.dataset.quick==='family'){f.guests=2;f.type='all';}
      navigateExplore(f);return;
    }
    if(action==='compare-listing'){
      const existing=state.compareListings.findIndex(x=>x.id===id);
      if(existing>=0){state.compareListings.splice(existing,1);toast('Removed from comparison.');}
      else {const item=state.listings.find(x=>x.id===id);if(!item){toast('Refresh the results and try again.',true);return;}if(state.compareListings.length>=3){toast('Compare up to three places at a time.',true);return;}state.compareListings.push(item);toast('Added to comparison.');}
      const button=$(`[data-action="compare-listing"][data-id="${CSS.escape(id)}"]`);if(button){const added=state.compareListings.some(x=>x.id===id);button.classList.toggle('selected',added);button.textContent=added?'✓ Added':'＋ Compare';}
      const dockRoot=$('#compare-dock-root');if(dockRoot)dockRoot.innerHTML=compareDockMarkup();return;
    }
    if(action==='compare-view'){openCompareModal();return;}
    if(action==='compare-clear') {state.compareListings=[];$('#modal-root').innerHTML='';const dockRoot=$('#compare-dock-root');if(dockRoot)dockRoot.innerHTML='';$$('[data-action="compare-listing"]').forEach(button=>{button.classList.remove('selected');button.textContent='＋ Compare';});return;}
    if(action==='compare-remove'){state.compareListings=state.compareListings.filter(x=>x.id!==id);const selected=state.compareListings.some(x=>x.id===id);const cardButton=$(`[data-action="compare-listing"][data-id="${CSS.escape(id)}"]`);if(cardButton){cardButton.classList.toggle('selected',selected);cardButton.textContent=selected?'✓ Added':'＋ Compare';}if(state.compareListings.length>=2)openCompareModal();else{$('#modal-root').innerHTML='';const dockRoot=$('#compare-dock-root');if(dockRoot)dockRoot.innerHTML=compareDockMarkup();}return;}
    if(action==='page'){const f=readExploreFilters();navigateExplore({...f,page:el.dataset.page});return;}
    if(action==='trip-tab'){state.tripTab=el.dataset.tab;await renderTrips();return;}
    if(action==='admin-tab'){state.adminTab=el.dataset.tab;await renderAdmin();return;}
    if(action==='verification-page'){state.verificationPage=Math.max(1,Number(el.dataset.page)||1);await renderAdmin();return;}
    if(action==='scroll-reserve'){$('#reserve-form')?.scrollIntoView({behavior:'smooth',block:'center'});$('#reserve-form input[name=start_date]')?.focus();return;}
    if(action==='share'){try{await navigator.clipboard.writeText(location.href);toast('Listing link copied.');}catch{toast('Copy this page URL to share it.');}return;}
    if(action==='gallery-open'){state.galleryIndex=Math.max(0,Number(el.dataset.index)||0);renderGalleryLightbox();return;}
    if(action==='gallery-prev'){state.galleryIndex=(state.galleryIndex-1+state.gallery.length)%state.gallery.length;renderGalleryLightbox();return;}
    if(action==='gallery-next'){state.galleryIndex=(state.galleryIndex+1)%state.gallery.length;renderGalleryLightbox();return;}
    if(action==='lightbox-close'&&event.target===el){$('#modal-root').innerHTML='';return;}
    if(action==='new-support'){try{const r=await post('/messages/threads',{thread_type:'support'});location.href=`/messages.html?thread_id=${encodeURIComponent(r.thread_id)}`;}catch(e){toast(e.message,true);}return;}
    if(action==='new-admin-support'){openAdminSupportForm();return;}
    if(action==='admin-refresh-messages'){await renderAdmin();return;}
    if(action==='start-listing-chat'){if(!state.user){authModal();return;}if(state.user.role!=='admin'&&state.user.verification_status!=='Verified'){toast('Complete ID verification before contacting other members.',true);return;}try{const r=await post('/messages/threads',{thread_type:'listing',listing_id:el.dataset.listing,recipient_id:el.dataset.recipient||''});location.href=`/messages.html?thread_id=${encodeURIComponent(r.thread_id)}`;}catch(e){toast(e.message,true);}return;}
    if(action==='manage-listing-photos'){openListingPhotoManager(id);return;}
    if(action==='remove-listing-photo'){if(!confirm('Remove this photo from the listing?'))return;try{await api(`/listings/${encodeURIComponent(el.dataset.listing)}/photos/${encodeURIComponent(id)}`,{method:'DELETE'});await openListingPhotoManager(el.dataset.listing);}catch(e){toast(e.message,true);}return;}
    if(action==='lightbox-close'&&event.target===el){$('#modal-root').innerHTML='';return;}
    if(action==='print'){window.print();return;}
    if(action==='new-listing'){if(!state.user){authModal();return;}openListingForm();return;}
    if(action==='cancel-reservation'){if(!confirm('Cancel this reservation? If it was paid, the simulated payment will be marked Refunded.'))return;try{await post(`/reservations/${encodeURIComponent(id)}/cancel`,{});toast('Reservation cancelled.');await renderPage();}catch(e){toast(e.message,true);}return;}
    if(action==='accept-reservation'){try{await post(`/reservations/${encodeURIComponent(id)}/accept`,{});toast('Reservation moved to Reserved.');await renderPage();}catch(e){toast(e.message,true);}return;}
    if(action==='admin-override-reservation'){const select=$(`#admin-status-${CSS.escape(id)}`);if(!select)return;const nextStatus=select.value;if(!confirm(`Override this reservation to ${nextStatus}? The change will be recorded in the status log.`))return;try{await patch(`/admin/reservations/${encodeURIComponent(id)}`,{status:nextStatus});toast('Reservation status overridden and logged.');await renderAdmin();}catch(e){toast(e.message,true);}return;}
    if(action==='cod-paid'){if(!confirm('Confirm you received the COD payment?'))return;try{await post(`/reservations/${encodeURIComponent(id)}/cod-paid`,{});toast('COD payment marked paid.');await renderPage();}catch(e){toast(e.message,true);}return;}
    if(action==='verify-id'){const reason=$(`#reason-${CSS.escape(id)}`)?.value||'';try{await patch(`/admin/verifications/${encodeURIComponent(id)}`,{status:el.dataset.status,reason});toast(`ID ${el.dataset.status.toLowerCase()}.`);await renderAdmin();}catch(e){toast(e.message,true);}return;}
    if(action==='archive-listing'){if(!confirm('Archive this listing?'))return;try{await api(`/listings/${encodeURIComponent(id)}`,{method:'DELETE'});toast('Listing archived.');await renderAdmin();}catch(e){toast(e.message,true);}return;}
    if(action==='toggle-user'){try{await patch(`/admin/users/${encodeURIComponent(id)}`,{is_active:el.dataset.active!=='1'});toast('User account updated.');await renderAdmin();}catch(e){toast(e.message,true);}return;}
    if(action==='review'){openReviewForm(id);return;}
  }
  async function handleChange(el) {
    if(el.dataset.change==='photo-select'){const files=[...(el.files||[])];const maxFiles=Number(el.dataset.maxFiles||10);if(files.length>maxFiles){toast(`Choose no more than ${maxFiles} additional image(s).`,true);el.value='';return;}if(files.some(f=>f.size>3*1024*1024)){toast('Each image must be 3 MB or smaller.',true);el.value='';return;}const target=el.closest('form')?.querySelector('#new-photo-previews, #manager-photo-previews');if(target)target.innerHTML=files.map((f,i)=>`<div class="photo-preview"><img src="${URL.createObjectURL(f)}" alt="Selected photo ${i+1}"><span>Photo ${i+1}</span></div>`).join('');return;}
    if(el.dataset.change==='sort'){const f=readExploreFilters();navigateExplore({...f,sort:el.value,page:1});return;}
    if(el.dataset.change==='user-role'){try{await patch(`/admin/users/${encodeURIComponent(el.dataset.id)}`,{role:el.value});toast('User role updated.');}catch(e){toast(e.message,true);await renderAdmin();}return;}
    if(el.id==='payment-method'){$('#online-fields')?.classList.toggle('hidden',el.value==='COD');$('#cod-fields')?.classList.toggle('hidden',el.value!=='COD');}
  }
  document.addEventListener('submit',async event=>{
    const form=event.target.closest('form[data-form]');if(!form)return;event.preventDefault();const submit=$('button[type="submit"]',form)||$('button:not([type])',form);if(submit){submit.disabled=true;submit.dataset.oldText=submit.textContent;submit.textContent='Please wait…';}
    try{await handleSubmit(form);}catch(e){toast(e.message||'Something went wrong.',true);}finally{if(submit&&submit.isConnected){submit.disabled=false;submit.textContent=submit.dataset.oldText||'Submit';}}
  });
  document.addEventListener('click',event=>{const el=event.target.closest('[data-action]');if(!el)return;clickAction(el,event).catch(e=>toast(e.message,true));});
  document.addEventListener('change',event=>{const el=event.target.closest('[data-change],#payment-method,[data-price-number]');if(!el)return;if(el.dataset.change||el.id==='payment-method')handleChange(el).catch(e=>toast(e.message,true));if(el.matches('[data-price-number]'))syncPriceControls(el.closest('form'),el.dataset.priceNumber);});
  document.addEventListener('input',event=>{const el=event.target.closest('[data-price-range],[data-price-number]');if(el)syncPriceControls(el.closest('form'),el.dataset.priceRange||el.dataset.priceNumber||'');});
  document.addEventListener('keydown',event=>{if(event.key==='Escape'&&$('#filter-panel.mobile-open')){ $('#filter-panel').classList.remove('mobile-open');$('.filter-backdrop')?.classList.remove('visible');document.body.classList.remove('filter-lock'); }});

  async function init() {
    $('#app').innerHTML='<div class="page-loading"><span class="spinner"></span><p>Connecting securely to BOARDz…</p></div>';
    try {
      const boot=await api('/auth/csrf');state.csrf=boot.csrf||'';state.user=boot.user||null;
      if(!state.csrf){const me=await api('/auth/me');state.csrf=me.csrf;state.user=me.user;}
      try { state.features = await api('/feature-status'); } catch { state.features = { notifications:false, reports:false, view_count:false }; }
      await renderPage();
    } catch(e) { loadingError(e.message); }
  }
  init();
})();
