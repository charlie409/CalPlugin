(function () {
	'use strict';

	function parseLocal(value) {
		var match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
		if (!match) {
			return null;
		}
		return new Date(
			Number(match[1]),
			Number(match[2]) - 1,
			Number(match[3]),
			Number(match[4] || 0),
			Number(match[5] || 0),
			Number(match[6] || 0)
		);
	}

	function pad(n) {
		return n < 10 ? '0' + n : String(n);
	}

	function ymd(date) {
		return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
	}

	function addDays(date, days) {
		var next = new Date(date.getTime());
		next.setDate(next.getDate() + days);
		return next;
	}

	function startOfDay(date) {
		return new Date(date.getFullYear(), date.getMonth(), date.getDate());
	}

	function startOfWeek(date, weekStartsOn) {
		var day = date.getDay();
		var diff = (day - weekStartsOn + 7) % 7;
		return startOfDay(addDays(date, -diff));
	}

	function sameDay(a, b) {
		return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
	}

	function overlapsDay(event, day) {
		var start = event._start;
		var end = event._end || start;
		var dayStart = startOfDay(day);
		var dayEnd = addDays(dayStart, 1);
		return start < dayEnd && end >= dayStart;
	}

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (key) {
			var value = attrs[key];
			if (value === null || value === undefined || value === false) {
				return;
			}
			if (key === 'className') {
				node.className = value;
			} else if (key === 'text') {
				node.textContent = value;
			} else if (key === 'html') {
				node.innerHTML = value;
			} else if (key.indexOf('on') === 0 && typeof value === 'function') {
				node.addEventListener(key.slice(2).toLowerCase(), value);
			} else if (key === 'style' && typeof value === 'object') {
				Object.keys(value).forEach(function (prop) {
					node.style[prop] = value[prop];
				});
			} else if (key === 'tabIndex') {
				node.tabIndex = value;
			} else {
				node.setAttribute(key, value === true ? '' : String(value));
			}
		});
		(children || []).forEach(function (child) {
			if (child === null || child === undefined || child === false) {
				return;
			}
			node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
		});
		return node;
	}

	function Calendar(root, config) {
		this.root = root;
		this.config = config;
		this.strings = config.strings || {};
		this.events = [];
		this.view = config.view || 'month';
		this.cursor = parseLocal((config.today || ymd(new Date())) + ' 12:00:00') || new Date();
		this.search = '';
		this.dateFilter = 'any';
		this.typeFilter = '';
		this.locationFilter = '';
		this.hostFilter = '';
		this.tagFilter = '';
		this.page = 1;
		this.active = null;
		this.loading = true;
		this.error = '';
		this.root.style.setProperty('--calplugin-accent', config.accent || '#0f6e6b');
		this.root.style.setProperty('--calplugin-bg', config.background || '#ffffff');
		this.root.style.setProperty('--calplugin-title', config.titleColor || '#111111');
		this.root.style.setProperty('--calplugin-ink', config.textColor || '#111111');
		this.root.style.setProperty('--calplugin-title-size', (config.titleSize || 24) + 'px');
		this.root.style.setProperty('--calplugin-gap', (config.spacing || 32) + 'px');
		this.root.classList.add('calplugin-theme-' + (config.theme || 'light'));
		if (config.width) {
			this.root.style.maxWidth = config.width + 'px';
		} else {
			this.root.style.maxWidth = 'none';
		}
		this.slide = 0;
		this.pageSlide = 0;
		this.filtersOpen = false;
		this.onKey = this.onKey.bind(this);
		this.autoplayTimer = null;
	}

	Calendar.prototype.mount = function () {
		var self = this;
		this.root.innerHTML = '';
		this.shell = el('div', { className: 'calplugin-shell' });
		this.root.appendChild(this.shell);
		this.render();
		this.load();
		document.addEventListener('keydown', this.onKey);
		window.addEventListener('hashchange', function () {
			self.openFromHash();
		});
	};

	Calendar.prototype.load = function () {
		var self = this;
		var url = this.config.restUrl;
		if (this.config.showPast) {
			url += (url.indexOf('?') === -1 ? '?' : '&') + 'include_past=1';
		}
		fetch(url, { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					throw new Error('Request failed');
				}
				return response.json();
			})
			.then(function (data) {
				self.events = (data.events || []).map(function (event) {
					event._start = self.eventDate(event, 'start');
					event._end = self.eventDate(event, 'end') || event._start;
					return event;
				});
				self.loading = false;
				self.render();
				self.openFromHash();
			})
			.catch(function () {
				self.loading = false;
				self.error = self.strings.noEvents || 'Unable to load events.';
				self.render();
			});
	};

	Calendar.prototype.eventDate = function (event, which) {
		if (this.config.visitorLocalTime && !event.allDay && event[which + 'Utc']) {
			var utc = new Date(event[which + 'Utc']);
			if (!isNaN(utc.getTime())) {
				return utc;
			}
		}
		return parseLocal(event[which]);
	};

	Calendar.prototype.formatTime = function (date) {
		if (!date) {
			return '';
		}
		var hours = date.getHours();
		var minutes = pad(date.getMinutes());
		if (String(this.config.timeFormat) === '24') {
			return pad(hours) + ':' + minutes;
		}
		var suffix = hours >= 12 ? 'PM' : 'AM';
		var hour12 = hours % 12;
		if (hour12 === 0) {
			hour12 = 12;
		}
		return hour12 + ':' + minutes + ' ' + suffix;
	};

	Calendar.prototype.timeRange = function (event) {
		if (!event || event.allDay) {
			return this.strings.allDay || 'All day';
		}
		var start = this.formatTime(event._start);
		var end = event._end ? this.formatTime(event._end) : '';
		return end ? start + ' – ' + end : start;
	};

	Calendar.prototype.clockTime = function (event) {
		if (!event || event.allDay) {
			return this.strings.allDay || 'All day';
		}
		return this.formatTime(event._start);
	};

	Calendar.prototype.formatDay = function (date, options) {
		try {
			return new Intl.DateTimeFormat(this.config.locale || undefined, options).format(date);
		} catch (e) {
			return ymd(date);
		}
	};

	Calendar.prototype.whenLabel = function (event) {
		var start = event._start;
		var end = event._end;
		if (!start) {
			return '';
		}
		var datePart = this.formatDay(start, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
		if (event.allDay) {
			if (end && !sameDay(start, end)) {
				return datePart + ' – ' + this.formatDay(end, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }) + ' · ' + (this.strings.allDay || 'All day');
			}
			return datePart + ' · ' + (this.strings.allDay || 'All day');
		}
		var time = this.formatTime(start);
		if (end && !sameDay(start, end)) {
			return datePart + ' ' + time + ' – ' + this.formatDay(end, { month: 'short', day: 'numeric' }) + ' ' + this.formatTime(end);
		}
		if (end) {
			time += ' – ' + this.formatTime(end);
		}
		return datePart + ' · ' + time;
	};

	Calendar.prototype.filtered = function () {
		var self = this;
		var query = this.search.trim().toLowerCase();
		var today = parseLocal((this.config.today || ymd(new Date())) + ' 00:00:00') || startOfDay(new Date());
		return this.events.filter(function (event) {
			if (!event._start) {
				return false;
			}
			if (query) {
				var hay = [event.title, event.location, event.host, event.excerpt, (event.type && event.type.name) || '', (event.tags || []).join(' ')].join(' ').toLowerCase();
				if (hay.indexOf(query) === -1) {
					return false;
				}
			}
			if (self.typeFilter && (!event.type || event.type.slug !== self.typeFilter)) {
				return false;
			}
			if (self.locationFilter && event.location !== self.locationFilter) {
				return false;
			}
			if (self.hostFilter && event.host !== self.hostFilter) {
				return false;
			}
			if (self.tagFilter && (!event.tags || event.tags.indexOf(self.tagFilter) === -1)) {
				return false;
			}
			return self.matchesDateFilter(event, today);
		});
	};

	Calendar.prototype.matchesDateFilter = function (event, today) {
		var filter = this.dateFilter;
		if (!filter || filter === 'any') {
			return true;
		}
		var start = startOfDay(event._start);
		var end = startOfDay(event._end || event._start);
		if (filter === 'today') {
			return start <= today && end >= today;
		}
		if (filter === 'tomorrow') {
			var tomorrow = addDays(today, 1);
			return start <= tomorrow && end >= tomorrow;
		}
		if (filter === 'week') {
			var weekStart = startOfWeek(today, Number(this.config.weekStartsOn) || 0);
			var weekEnd = addDays(weekStart, 6);
			return start <= weekEnd && end >= weekStart;
		}
		if (filter === 'month') {
			var monthStart = new Date(today.getFullYear(), today.getMonth(), 1);
			var monthEnd = new Date(today.getFullYear(), today.getMonth() + 1, 0);
			return start <= monthEnd && end >= monthStart;
		}
		if (filter === 'next') {
			var nextStart = new Date(today.getFullYear(), today.getMonth() + 1, 1);
			var nextEnd = new Date(today.getFullYear(), today.getMonth() + 2, 0);
			return start <= nextEnd && end >= nextStart;
		}
		return true;
	};

	Calendar.prototype.uniqueValues = function (key) {
		var seen = {};
		var values = [];
		this.events.forEach(function (event) {
			var value = event[key];
			if (value && !seen[value]) {
				seen[value] = true;
				values.push(value);
			}
		});
		values.sort();
		return values;
	};

	Calendar.prototype.isAgendaView = function () {
		return this.view === 'list' || this.view === 'grid' || this.view === 'masonry' || this.view === 'carousel' || this.view === 'slider';
	};

	Calendar.prototype.show = function (key) {
		return this.config[key] !== false;
	};

	Calendar.prototype.render = function () {
		var self = this;
		this.shell.innerHTML = '';

		var showTitle = this.config.showTitle !== false;
		var showCaption = this.config.showCaption !== false && this.config.caption;
		if (showTitle || showCaption) {
			var headerKids = [];
			if (showTitle) {
				headerKids.push(el('h2', { className: 'calplugin-title', text: this.config.title || '' }));
			}
			if (showCaption) {
				headerKids.push(el('p', { className: 'calplugin-caption', text: this.config.caption }));
			}
			this.shell.appendChild(el('div', { className: 'calplugin-header', style: { textAlign: this.config.titleAlign || 'center' } }, headerKids));
		}

		var toolbar = el('div', { className: 'calplugin-toolbar' });
		if (!this.isAgendaView() && (this.config.showNav !== false || this.config.showPeriod !== false)) {
			var navKids = [];
			if (this.config.showNav !== false) {
				navKids.push(el('button', { type: 'button', className: 'calplugin-iconbtn', 'aria-label': this.strings.previous || 'Previous', text: '‹', onClick: function () { self.shift(-1); } }));
				navKids.push(el('button', { type: 'button', className: 'calplugin-iconbtn', 'aria-label': this.strings.next || 'Next', text: '›', onClick: function () { self.shift(1); } }));
				navKids.push(el('button', { type: 'button', className: 'calplugin-btn', text: this.strings.today || 'Today', onClick: function () { self.goToday(); } }));
			}
			if (this.config.showPeriod !== false) {
				navKids.push(el('div', { className: 'calplugin-period', text: this.periodLabel() }));
			}
			toolbar.appendChild(el('div', { className: 'calplugin-nav' }, navKids));
		}

		if (this.config.showSwitcher) {
			var views = el('div', { className: 'calplugin-views', role: 'tablist' });
			['month', 'week', 'day', 'list', 'grid', 'masonry', 'carousel', 'slider'].forEach(function (view) {
				views.appendChild(
					el('button', {
						type: 'button',
						className: 'calplugin-view' + (self.view === view ? ' is-active' : ''),
						text: self.strings[view] || view,
						onClick: function () {
							self.view = view;
							self.page = 1;
							self.render();
						},
					})
				);
			});
			toolbar.appendChild(views);
		}

		if (this.config.showPrint) {
			toolbar.appendChild(el('button', { type: 'button', className: 'calplugin-btn', text: this.strings.print || 'Print', onClick: function () { window.print(); } }));
		}

		if (this.config.showSearch) {
			var search = el('input', {
				className: 'calplugin-search',
				type: 'search',
				placeholder: this.strings.search || 'Search events',
				value: this.search,
				'aria-label': this.strings.search || 'Search events',
			});
			search.addEventListener('input', function () {
				self.search = search.value;
				self.page = 1;
				self.renderBodyOnly();
			});
			toolbar.appendChild(search);
		}
		if (this.config.showFilters && !this.isAgendaView()) {
			var calendarFilters = this.renderFilters();
			if (calendarFilters.childNodes.length) {
				calendarFilters.className += ' is-inline';
				toolbar.appendChild(calendarFilters);
			}
		}
		if (toolbar.childNodes.length) {
			this.shell.appendChild(toolbar);
		}

		if (this.config.showFilters && this.isAgendaView()) {
			if (this.config.filtersStyle === 'popup') {
				this.shell.appendChild(el('button', {
					type: 'button',
					className: 'calplugin-btn',
					text: this.strings.filters || 'Filters',
					onClick: function () { self.filtersOpen = !self.filtersOpen; self.render(); },
				}));
				if (this.filtersOpen) {
					this.shell.appendChild(this.renderFilters());
				}
			} else {
				this.shell.appendChild(this.renderFilters());
			}
		}

		this.body = el('div', { className: 'calplugin-body' });
		this.shell.appendChild(this.body);
		this.renderBody();
		this.bindChrome();

		if (this.active) {
			this.shell.appendChild(this.renderDialog(this.active));
			this.fillMap(this.active);
		}
	};

	Calendar.prototype.renderBodyOnly = function () {
		if (!this.body) {
			this.render();
			return;
		}
		this.renderBody();
		var existing = this.shell.querySelector('.calplugin-overlay');
		if (existing) {
			existing.remove();
		}
		if (this.active) {
			this.shell.appendChild(this.renderDialog(this.active));
			this.fillMap(this.active);
		}
		var search = this.shell.querySelector('.calplugin-search');
		if (search && document.activeElement !== search) {
			search.focus();
			search.setSelectionRange(search.value.length, search.value.length);
		}
	};

	Calendar.prototype.renderFilters = function () {
		var self = this;
		var wrap = el('div', { className: 'calplugin-filters' });
		if (this.config.filterDate) {
			wrap.appendChild(this.select(this.strings.date || 'Date', this.dateFilter, [
				['any', this.strings.date || 'Date'],
				['today', this.strings.todayFilter || 'Today'],
				['tomorrow', this.strings.tomorrow || 'Tomorrow'],
				['week', this.strings.thisWeek || 'This week'],
				['month', this.strings.thisMonth || 'This month'],
				['next', this.strings.nextMonth || 'Next month'],
			], function (value) {
				self.dateFilter = value;
				self.page = 1;
				self.render();
			}, true));
		}

		if (this.config.filterType !== false) {
			var types = [['', this.strings.eventType || 'Event Type']];
			this.events.forEach(function (event) {
				if (event.type && !types.some(function (row) { return row[0] === event.type.slug; })) {
					types.push([event.type.slug, event.type.name]);
				}
			});
			wrap.appendChild(this.select(this.strings.eventType || 'Event Type', this.typeFilter, types, function (value) {
				self.typeFilter = value;
				self.page = 1;
				self.render();
			}));
		}

		if (this.config.filterVenue) {
			var locations = [['', this.strings.venue || 'Venue']].concat(this.uniqueValues('location').map(function (value) { return [value, value]; }));
			wrap.appendChild(this.select(this.strings.venue || 'Venue', this.locationFilter, locations, function (value) {
				self.locationFilter = value;
				self.page = 1;
				self.render();
			}));
		}

		if (this.config.filterHost) {
			var hosts = [['', this.strings.host || 'Host']].concat(this.uniqueValues('host').map(function (value) { return [value, value]; }));
			wrap.appendChild(this.select(this.strings.host || 'Host', this.hostFilter, hosts, function (value) {
				self.hostFilter = value;
				self.page = 1;
				self.render();
			}));
		}

		if (this.config.filterTags) {
			var tags = [['', this.strings.tags || 'Tags']];
			this.events.forEach(function (event) {
				(event.tags || []).forEach(function (tag) {
					if (tag && !tags.some(function (row) { return row[0] === tag; })) {
						tags.push([tag, tag]);
					}
				});
			});
			wrap.appendChild(this.select(this.strings.tags || 'Tags', this.tagFilter, tags, function (value) {
				self.tagFilter = value;
				self.page = 1;
				self.render();
			}));
		}
		return wrap.childNodes.length ? wrap : el('div');
	};

	Calendar.prototype.select = function (label, current, options, onChange, skipBlankLabel) {
		var node = el('select', { className: 'calplugin-select', 'aria-label': label });
		options.forEach(function (option) {
			if (skipBlankLabel && option[0] === 'any') {
				node.appendChild(el('option', { value: option[0], text: option[1] }));
				return;
			}
			node.appendChild(el('option', { value: option[0], text: option[1] }));
		});
		node.value = current;
		node.addEventListener('change', function () {
			onChange(node.value);
		});
		return node;
	};

	Calendar.prototype.periodLabel = function () {
		if (this.view === 'day') {
			return this.cursor.getDate() + ' ' + this.formatDay(this.cursor, { month: 'long' }) + ' ' + this.cursor.getFullYear();
		}
		if (this.view === 'week') {
			var start = startOfWeek(this.cursor, Number(this.config.weekStartsOn) || 0);
			var end = addDays(start, 6);
			var startLabel = this.formatDay(start, { month: 'short', year: 'numeric' });
			var endLabel = this.formatDay(end, { month: 'short', year: 'numeric' });
			return startLabel === endLabel ? startLabel : startLabel + ' – ' + endLabel;
		}
		return this.formatDay(this.cursor, { month: 'long', year: 'numeric' });
	};

	Calendar.prototype.shift = function (direction) {
		if (this.view === 'week') {
			this.cursor = addDays(this.cursor, direction * 7);
		} else if (this.view === 'day') {
			this.cursor = addDays(this.cursor, direction);
		} else {
			this.cursor = new Date(this.cursor.getFullYear(), this.cursor.getMonth() + direction, 1);
		}
		this.page = 1;
		this.render();
	};

	Calendar.prototype.goToday = function () {
		this.cursor = parseLocal((this.config.today || ymd(new Date())) + ' 12:00:00') || new Date();
		this.page = 1;
		this.render();
	};

	Calendar.prototype.renderBody = function () {
		this.body.innerHTML = '';
		if (this.loading) {
			this.body.appendChild(el('div', { className: 'calplugin-status', text: this.strings.loading || 'Loading events…' }));
			return;
		}
		var events = this.filtered();
		if (this.view === 'month') {
			this.body.appendChild(this.renderMonth(events));
			return;
		}
		if (this.view === 'week') {
			this.body.appendChild(this.renderWeek(events));
			return;
		}
		if (this.view === 'day') {
			this.body.appendChild(this.renderDay(events));
			return;
		}
		var monthStart = new Date(this.cursor.getFullYear(), this.cursor.getMonth(), 1);
		var monthEvents = events.filter(function (event) {
			var end = event._end || event._start;
			return end >= monthStart;
		});
		if (!monthEvents.length) {
			this.body.appendChild(el('div', { className: 'calplugin-empty', text: this.strings.noEvents || 'No events to show yet.' }));
			return;
		}
		var groups = this.groupEvents(monthEvents);
		var self = this;
		groups.forEach(function (group) {
			if (group.label && self.config.showGroupHeadings !== false) {
				self.body.appendChild(el('h3', { className: 'calplugin-group', text: group.label }));
			}
			if (self.view === 'grid' || self.view === 'masonry') {
				self.body.appendChild(self.renderGrid(group.events, self.view === 'masonry'));
			} else if (self.view === 'carousel' || self.view === 'slider') {
				self.body.appendChild(self.renderCarousel(group.events, self.view === 'slider'));
			} else {
				self.body.appendChild(self.renderList(group.events));
			}
		});
	};

	Calendar.prototype.renderMonth = function (events) {
		var self = this;
		var wrap = el('div');
		var weekStartsOn = Number(this.config.weekStartsOn) || 0;
		var weekdays = el('div', { className: 'calplugin-weekdays' });
		var labelDate = startOfWeek(new Date(2026, 0, 4), weekStartsOn);
		for (var i = 0; i < 7; i++) {
			weekdays.appendChild(el('div', { className: 'calplugin-weekday', text: this.formatDay(addDays(labelDate, i), { weekday: 'short' }) }));
		}
		wrap.className = 'calplugin-month-scroll';
		if (this.config.showWeekdays !== false) {
			wrap.appendChild(weekdays);
		}

		var grid = el('div', { className: 'calplugin-month' });
		var first = new Date(this.cursor.getFullYear(), this.cursor.getMonth(), 1);
		var gridStart = startOfWeek(first, weekStartsOn);
		var today = parseLocal((this.config.today || ymd(new Date())) + ' 12:00:00') || new Date();

		for (var cell = 0; cell < 42; cell++) {
			(function (index) {
				var day = addDays(gridStart, index);
				var dayEvents = events.filter(function (event) { return overlapsDay(event, day); });
				var dayNode = el('div', {
					className: 'calplugin-day' + (day.getMonth() !== self.cursor.getMonth() ? ' is-outside' : '') + (sameDay(day, today) ? ' is-today' : ''),
				});
				dayNode.appendChild(el('div', { className: 'calplugin-daynum', text: String(day.getDate()) }));
				dayEvents.slice(0, 3).forEach(function (event) {
					dayNode.appendChild(el('button', {
						type: 'button',
						className: 'calplugin-pill',
						style: { background: event.color || self.config.accent },
						title: event.title,
						onClick: function () { self.open(event); },
					}, [
						el('span', { className: 'calplugin-pill-title', text: event.title }),
						self.show('showTime') ? el('span', { className: 'calplugin-pill-time', text: event.allDay ? (self.strings.allDay || 'All day') : self.timeRange(event) }) : null,
					]));
				});
				if (dayEvents.length > 3) {
					dayNode.appendChild(el('button', {
						type: 'button',
						className: 'calplugin-more',
						text: '+' + (dayEvents.length - 3) + ' ' + (self.strings.more || 'more'),
						onClick: function () {
							self.view = 'list';
							self.cursor = day;
							self.render();
						},
					}));
				}
				grid.appendChild(dayNode);
			})(cell);
		}
		wrap.appendChild(grid);
		if (!events.length) {
			wrap.appendChild(el('div', { className: 'calplugin-empty', text: this.strings.noEvents || 'No events to show yet.' }));
		}
		return wrap;
	};

	Calendar.prototype.renderWeek = function (events) {
		var self = this;
		var weekStartsOn = Number(this.config.weekStartsOn) || 0;
		var start = startOfWeek(this.cursor, weekStartsOn);
		var startHour = Number(this.config.weekStartHour);
		var endHour = Number(this.config.weekEndHour);
		if (isNaN(startHour)) startHour = 6;
		if (isNaN(endHour) || endHour <= startHour) endHour = 23;
		var weekEnd = addDays(start, 7);
		var hours = endHour - startHour;
		var today = parseLocal((this.config.today || ymd(new Date())) + ' 12:00:00') || new Date();
		var grid = el('div', { className: 'calplugin-week' });
		grid.style.setProperty('--calplugin-hours', String(hours));

		grid.appendChild(el('div', { className: 'calplugin-week-head' }));
		for (var d = 0; d < 7; d++) {
			var day = addDays(start, d);
			grid.appendChild(el('div', {
				className: 'calplugin-week-head' + (sameDay(day, today) ? ' is-today' : ''),
			}, [
				el('span', { className: 'calplugin-week-dow', text: this.formatDay(day, { weekday: 'short' }) + ' ' }),
				el('span', { className: 'calplugin-week-dom', text: String(day.getDate()) }),
			]));
		}

		var hasAllDay = events.some(function (event) {
			return event.allDay && event._start < weekEnd && (event._end || event._start) >= start;
		});
		if (hasAllDay) {
			grid.appendChild(el('div', { className: 'calplugin-allday-label', text: this.strings.allDay || 'All day' }));
			for (var a = 0; a < 7; a++) {
				(function (day) {
					var cell = el('div', { className: 'calplugin-allday' });
					events.filter(function (event) { return event.allDay && overlapsDay(event, day); }).forEach(function (event) {
						cell.appendChild(el('button', {
							type: 'button',
							className: 'calplugin-pill',
							style: { background: event.color || self.config.accent },
							text: event.title,
							onClick: function () { self.open(event); },
						}));
					});
					grid.appendChild(cell);
				})(addDays(start, a));
			}
		}

		var labels = el('div', { className: 'calplugin-gutter' });
		for (var h = startHour; h < endHour; h++) {
			var stamp = new Date(2026, 0, 1, h, 0, 0);
			var labelText = h === startHour ? '' : this.formatTime(stamp);
			labels.appendChild(el('div', { className: 'calplugin-hour-label', style: { height: '48px' }, text: labelText }));
		}
		var nowStamp = new Date();
		var weekHasTodayNow = false;
		for (var nt = 0; nt < 7; nt++) {
			if (sameDay(addDays(start, nt), nowStamp)) weekHasTodayNow = true;
		}
		if (weekHasTodayNow) {
			var nowMinutes = nowStamp.getHours() * 60 + nowStamp.getMinutes();
			if (nowMinutes >= startHour * 60 && nowMinutes <= endHour * 60) {
				labels.appendChild(el('div', {
					className: 'calplugin-now-label is-gutter',
					style: { top: (((nowMinutes - startHour * 60) / (hours * 60)) * 100) + '%' },
					text: this.formatTime(nowStamp),
				}));
			}
		}
		grid.appendChild(labels);

		for (var c = 0; c < 7; c++) {
			(function (day) {
				var col = el('div', { className: 'calplugin-col' });
				var now = new Date();
				var weekHasToday = false;
				for (var t = 0; t < 7; t++) {
					if (sameDay(addDays(start, t), now)) weekHasToday = true;
				}
				if (sameDay(day, now)) {
					var nowMin = now.getHours() * 60 + now.getMinutes();
					if (nowMin >= startHour * 60 && nowMin <= endHour * 60) {
						col.appendChild(el('div', {
							className: 'calplugin-now',
							style: { top: (((nowMin - startHour * 60) / (hours * 60)) * 100) + '%' },
						}));
					}
				}
				events.filter(function (event) { return !event.allDay && overlapsDay(event, day); }).forEach(function (event) {
					var dayStart = startOfDay(day);
					var dayEnd = addDays(dayStart, 1);
					var evStart = event._start < dayStart ? dayStart : event._start;
					var evEnd = event._end > dayEnd ? dayEnd : event._end;
					var startMin = evStart.getHours() * 60 + evStart.getMinutes();
					var endMin = evEnd.getHours() * 60 + evEnd.getMinutes();
					if (evEnd.getTime() === dayEnd.getTime()) {
						endMin = 24 * 60;
					}
					var rangeStart = startHour * 60;
					var rangeEnd = endHour * 60;
					var topMin = Math.max(startMin, rangeStart);
					var botMin = Math.min(Math.max(endMin, topMin + 30), rangeEnd);
					if (botMin <= rangeStart || topMin >= rangeEnd) {
						return;
					}
					var top = ((topMin - rangeStart) / (hours * 60)) * 100;
					var height = ((botMin - topMin) / (hours * 60)) * 100;
					col.appendChild(el('button', {
						type: 'button',
						className: 'calplugin-timed',
						style: {
							top: top + '%',
							height: Math.max(height, 8) + '%',
							background: event.color || self.config.accent,
						},
						title: self.formatTime(event._start) + ' ' + event.title,
						onClick: function () { self.open(event); },
					}, [
						el('span', { className: 'calplugin-timed-time', text: self.formatTime(event._start) }),
						el('span', { className: 'calplugin-timed-title', text: event.title }),
					]));
				});
				grid.appendChild(col);
			})(addDays(start, c));
		}
		return el('div', { className: 'calplugin-week-scroll' }, [grid]);
	};

	Calendar.prototype.isMobile = function () {
		return window.matchMedia && window.matchMedia('(max-width: 800px)').matches;
	};

	Calendar.prototype.pageSize = function () {
		if (this.config.showPager === false) {
			return 10000;
		}
		var mobile = this.isMobile();
		if (this.view === 'grid') {
			var rows = mobile ? (Number(this.config.rowsPerPageMobile) || 10) : (Number(this.config.rowsPerPage) || 10);
			var cols = mobile ? 1 : 3;
			return Math.max(1, rows * cols);
		}
		if (this.view === 'masonry') {
			return Math.max(1, mobile ? (Number(this.config.masonryPerPageMobile) || 12) : (Number(this.config.masonryPerPage) || 12));
		}
		if (this.view === 'slider') {
			return Math.max(1, Number(this.config.sliderCount) || 10);
		}
		return Math.max(1, mobile ? (Number(this.config.perPageMobile) || 10) : (Number(this.config.perPage) || 10));
	};

	Calendar.prototype.paginate = function (events) {
		var perPage = this.pageSize();
		var pages = Math.max(1, Math.ceil(events.length / perPage));
		if (this.page > pages) {
			this.page = pages;
		}
		var start = (this.page - 1) * perPage;
		return {
			slice: events.slice(start, start + perPage),
			pages: pages,
		};
	};

	Calendar.prototype.renderPager = function (pages) {
		var self = this;
		if (pages <= 1 || this.config.showPager === false) {
			return null;
		}
		return el('div', { className: 'calplugin-pager' }, [
			el('button', { type: 'button', className: 'calplugin-btn', text: this.strings.previousEvents || 'Previous Events', disabled: this.page <= 1, onClick: function () { self.page -= 1; self.render(); } }),
			el('button', { type: 'button', className: 'calplugin-btn', text: this.strings.nextEvents || 'Next Events', disabled: this.page >= pages, onClick: function () { self.page += 1; self.render(); } }),
		]);
	};

	Calendar.prototype.groupEvents = function (events) {
		var mode = this.config.groupBy || 'none';
		if (mode === 'none' || !mode) {
			return [{ label: '', events: events }];
		}
		var groups = [];
		var index = {};
		var self = this;
		events.forEach(function (event) {
			var key;
			var label;
			if (mode === 'year') {
				key = String(event._start.getFullYear());
				label = key;
			} else if (mode === 'day') {
				key = ymd(event._start);
				label = event._start.getDate() + ' ' + self.formatDay(event._start, { month: 'long', year: 'numeric' });
			} else {
				key = event._start.getFullYear() + '-' + pad(event._start.getMonth() + 1);
				label = self.formatDay(event._start, { month: 'long', year: 'numeric' });
			}
			if (!index[key]) {
				index[key] = { label: label, events: [] };
				groups.push(index[key]);
			}
			index[key].events.push(event);
		});
		return groups;
	};

	Calendar.prototype.dateBadge = function (event) {
		return el('div', { className: 'calplugin-datebadge' }, [
			el('span', { text: this.formatDay(event._start, { month: 'short' }) }),
			el('strong', { text: String(event._start.getDate()) }),
		]);
	};

	Calendar.prototype.clockLine = function (event) {
		return el('div', { className: 'calplugin-meta calplugin-clock' }, [
			el('span', { className: 'calplugin-clock-icon', 'aria-hidden': 'true' }),
			el('span', { text: this.clockTime(event) }),
		]);
	};

	Calendar.prototype.eventColor = function (event) {
		return (event && event.color) || this.config.accent || '#1a73e8';
	};

	Calendar.prototype.eventBits = function (event) {
		var bits = [];
		if (this.show('showEventType') && event.type) {
			bits.push(el('div', { className: 'calplugin-kicker', text: event.type.name }));
		}
		bits.push(el('span', { className: 'calplugin-cardtitle', text: event.title }));
		if (this.config.showWeekday) {
			bits.push(el('div', { className: 'calplugin-meta', text: this.formatDay(event._start, { weekday: 'long' }) }));
		}
		if (this.show('showVenue') && event.location) {
			bits.push(el('div', { className: 'calplugin-meta', text: event.location }));
		}
		if (this.config.showTags && event.tags && event.tags.length) {
			bits.push(el('div', { className: 'calplugin-meta', text: event.tags.join(', ') }));
		}
		if (this.show('showTime')) {
			bits.push(this.clockLine(event));
		}
		return bits;
	};

	Calendar.prototype.eventButton = function (event) {
		if (!this.config.showButton || !event.link) {
			return null;
		}
		return el('a', {
			className: 'calplugin-cta',
			href: event.link,
			target: '_blank',
			rel: 'noopener noreferrer',
			text: event.buttonText || this.config.buttonText || 'Get tickets',
			onClick: function (e) { e.stopPropagation(); },
		});
	};

	Calendar.prototype.renderList = function (events) {
		var self = this;
		var page = this.paginate(events);
		var list = el('div', { className: 'calplugin-list' });
		page.slice.forEach(function (event) {
			var details = [];
			if (self.show('showEventType') && event.type) {
				details.push(el('div', { className: 'calplugin-kicker', text: event.type.name }));
			}
			details.push(el('span', { className: 'calplugin-rowtitle', text: event.title }));
			if (self.config.showWeekday) {
				details.push(el('div', { className: 'calplugin-meta', text: self.formatDay(event._start, { weekday: 'long' }) }));
			}
			if (self.show('showVenue') && event.location) {
				details.push(el('div', { className: 'calplugin-meta', text: event.location }));
			}
			if (self.config.showTags && event.tags && event.tags.length) {
				details.push(el('div', { className: 'calplugin-meta', text: event.tags.join(', ') }));
			}
			if (self.show('showTime')) {
				details.push(self.clockLine(event));
			}
			if (self.show('showExcerpt') && event.excerpt) {
				details.push(el('div', { className: 'calplugin-excerpt', text: event.excerpt }));
			}
			var button = self.eventButton(event);
			if (button) {
				details.push(button);
			}
			var rowChildren = [
				self.show('showImage') ? (event.thumb || event.image ? el('img', { className: 'calplugin-thumb', src: event.thumb || event.image, alt: event.title }) : el('div', { className: 'calplugin-thumb', 'aria-hidden': 'true' })) : null,
				el('div', { className: 'calplugin-rowcopy' }, details),
			];
			var row = el('div', {
				className: 'calplugin-rowcard',
				style: { background: self.eventColor(event) },
				role: 'button',
				tabIndex: 0,
				onClick: function () { self.open(event); },
				onKeydown: function (e) {
					if (e.key === 'Enter' || e.key === ' ') {
						e.preventDefault();
						self.open(event);
					}
				},
			}, rowChildren);
			var badgeKids = [
				el('span', { text: self.formatDay(event._start, { month: 'short' }) }),
				el('strong', { text: String(event._start.getDate()) }),
			];
			list.appendChild(el('div', { className: 'calplugin-list-item' }, [
				self.config.showDate === false ? el('div') : el('div', { className: 'calplugin-datebadge' }, badgeKids),
				row,
			]));
		});
		var pager = this.renderPager(page.pages);
		if (pager) {
			list.appendChild(pager);
		}
		return list;
	};

	Calendar.prototype.renderCard = function (event, masonryIndex) {
		var self = this;
		var expanded = false;
		var excerptText = event.excerpt || '';
		var excerpt = el('div', { className: 'calplugin-excerpt', text: excerptText });
		var more = null;
		if (this.show('showExcerpt') && excerptText) {
			if (excerptText.length > 110) {
				excerpt.textContent = excerptText.slice(0, 110) + '…';
			}
			more = el('button', {
				type: 'button',
				className: 'calplugin-showmore',
				text: this.strings.showMore || 'Show More',
				onClick: function (e) {
					e.stopPropagation();
					expanded = !expanded;
					excerpt.textContent = expanded || excerptText.length <= 110 ? excerptText : excerptText.slice(0, 110) + '…';
					more.textContent = expanded ? (self.strings.showLess || 'Show Less') : (self.strings.showMore || 'Show More');
				},
			});
		}
		var mediaChildren = [];
		if (this.show('showImage') && (event.image || event.thumb)) {
			mediaChildren.push(el('img', { src: event.image || event.thumb, alt: event.title }));
		}
		mediaChildren.push(el('div', { className: 'calplugin-card-date' }, [
			el('span', { text: this.formatDay(event._start, { month: 'short' }) }),
			el('strong', { text: String(event._start.getDate()) }),
		]));
		var media = el('div', { className: 'calplugin-card-media' }, mediaChildren);
		if (masonryIndex !== null && masonryIndex !== undefined) {
			media.classList.add('is-masonry');
		}
		var body = this.eventBits(event).concat([
			this.show('showExcerpt') && event.excerpt ? excerpt : null,
			more,
			this.eventButton(event),
		]);
		return el('div', {
			className: 'calplugin-card',
			style: { background: 'transparent' },
			role: 'button',
			tabIndex: 0,
			onClick: function () { self.open(event); },
			onKeydown: function (e) {
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					self.open(event);
				}
			},
		}, [
			this.show('showImage') ? media : el('div', { className: 'calplugin-card-media is-plain' }, [
				el('div', { className: 'calplugin-card-date' }, [
					el('span', { text: this.formatDay(event._start, { month: 'short' }) }),
					el('strong', { text: String(event._start.getDate()) }),
				]),
			]),
			el('div', { className: 'calplugin-card-body', style: { background: this.eventColor(event) } }, body),
		]);
	};

	Calendar.prototype.renderGrid = function (events, masonry) {
		var self = this;
		var page = this.paginate(events);
		var grid = el('div', { className: masonry ? 'calplugin-masonry' : 'calplugin-grid' });
		page.slice.forEach(function (event, index) {
			grid.appendChild(self.renderCard(event, masonry ? index : null));
		});
		var wrap = el('div');
		wrap.appendChild(grid);
		var pager = this.renderPager(page.pages);
		if (pager) {
			wrap.appendChild(pager);
		}
		return wrap;
	};

	Calendar.prototype.carouselVisible = function () {
		var cols = this.isMobile() ? 1 : 3;
		var rows = this.isMobile() ? (Number(this.config.carouselRowsMobile) || 1) : (Number(this.config.carouselRows) || 1);
		return Math.max(1, cols * rows);
	};

	Calendar.prototype.renderCarousel = function (events, slider) {
		var self = this;
		var items = slider ? events.slice(0, Math.max(1, Number(this.config.sliderCount) || 10)) : events;
		if (!items.length) {
			return el('div', { className: 'calplugin-empty', text: this.strings.noEvents || 'No events to show yet.' });
		}
		var visible = slider ? 1 : this.carouselVisible();
		var pages = Math.max(1, Math.ceil(items.length / visible));
		if (this.slide >= pages) {
			this.slide = 0;
		}
		if (this.slide < 0) {
			this.slide = pages - 1;
		}
		var wrap = el('div', { className: slider ? 'calplugin-slider' : 'calplugin-carousel' });
		var showArrows = slider ? this.config.sliderArrows !== false : this.config.carouselArrows !== false;
		if (showArrows) {
			wrap.appendChild(el('button', {
				type: 'button',
				className: 'calplugin-chevron calplugin-carousel-prev',
				'aria-label': this.strings.previous || 'Previous',
				text: '‹',
				style: slider && this.config.sliderControls ? { color: this.config.sliderControls } : null,
				onClick: function () {
					self.slide = (self.slide - 1 + pages) % pages;
					self.render();
				},
			}));
		}
		if (slider) {
			var stage = el('div', { className: 'calplugin-slide-stage' });
			stage.appendChild(this.renderSlide(items[this.slide]));
			wrap.appendChild(stage);
		} else {
			var track = el('div', { className: 'calplugin-carousel-track' });
			track.style.gap = (Number(this.config.carouselSpacing) || 20) + 'px';
			var start = this.slide * visible;
			for (var i = 0; i < visible; i++) {
				var event = items[start + i];
				if (!event) {
					break;
				}
				track.appendChild(this.renderCard(event, null));
			}
			wrap.appendChild(track);
		}
		if (showArrows) {
			wrap.appendChild(el('button', {
				type: 'button',
				className: 'calplugin-chevron calplugin-carousel-next',
				'aria-label': this.strings.next || 'Next',
				text: '›',
				style: slider && this.config.sliderControls ? { color: this.config.sliderControls } : null,
				onClick: function () {
					self.slide = (self.slide + 1) % pages;
					self.render();
				},
			}));
		}
		var showDots = slider ? this.config.sliderPagination !== 'none' : this.config.carouselPagination !== false;
		if (showDots && pages > 1) {
			var dots = el('div', { className: 'calplugin-dots' });
			for (var d = 0; d < pages; d++) {
				(function (index) {
					dots.appendChild(el('button', {
						type: 'button',
						className: 'calplugin-dot' + (index === self.slide ? ' is-active' : ''),
						'aria-label': String(index + 1),
						onClick: function () {
							self.slide = index;
							self.render();
						},
					}));
				})(d);
			}
			wrap.appendChild(dots);
		}
		wrap.setAttribute('data-calplugin-swipe', slider ? (this.config.sliderSwipe === false ? '0' : '1') : (this.config.carouselSwipe === false ? '0' : '1'));
		return wrap;
	};

	Calendar.prototype.renderSlide = function (event) {
		var self = this;
		var excerptText = event.excerpt || '';
		var excerpt = excerptText.length > 160 ? excerptText.slice(0, 160) + '…' : excerptText;
		var copy = this.eventBits(event);
		if (this.show('showExcerpt') && excerpt) {
			copy.push(el('div', { className: 'calplugin-excerpt', text: excerpt }));
		}
		if (this.show('showExcerpt') && excerptText.length > 160) {
			copy.push(el('span', { className: 'calplugin-showmore', text: this.strings.showMore || 'Show More' }));
		}
		var button = this.eventButton(event);
		if (button) {
			copy.push(button);
		}
		return el('div', {
			className: 'calplugin-slide',
			role: 'button',
			tabIndex: 0,
			onClick: function () { self.open(event); },
		}, [
			this.config.showDate === false ? null : this.dateBadge(event),
			el('div', { className: 'calplugin-slide-copy', style: { background: this.eventColor(event) } }, copy),
			this.show('showImage') ? el('div', { className: 'calplugin-slide-media' }, [
				event.image || event.thumb ? el('img', { src: event.image || event.thumb, alt: event.title }) : null,
			]) : null,
		]);
	};

	Calendar.prototype.bindChrome = function () {
		var self = this;
		if (this.autoplayTimer) {
			clearInterval(this.autoplayTimer);
			this.autoplayTimer = null;
		}
		var stage = this.shell.querySelector('[data-calplugin-swipe]');
		if (stage && stage.getAttribute('data-calplugin-swipe') === '1') {
			var startX = 0;
			stage.addEventListener('touchstart', function (e) {
				startX = e.changedTouches[0].clientX;
			}, { passive: true });
			stage.addEventListener('touchend', function (e) {
				var dx = e.changedTouches[0].clientX - startX;
				if (Math.abs(dx) < 40) {
					return;
				}
				self.slide += dx < 0 ? 1 : -1;
				self.render();
			}, { passive: true });
		}
		var auto = (this.view === 'carousel' && this.config.carouselAutoplay) || (this.view === 'slider' && this.config.sliderAutoplay);
		if (auto) {
			var wait = this.view === 'slider' ? (Number(this.config.sliderDuration) || 600) + 2400 : 4000;
			this.autoplayTimer = setInterval(function () {
				self.slide += 1;
				self.render();
			}, wait);
		}
	};

	Calendar.prototype.renderDay = function (events) {
		var self = this;
		var day = startOfDay(this.cursor);
		var startHour = Number(this.config.weekStartHour);
		var endHour = Number(this.config.weekEndHour);
		if (isNaN(startHour)) startHour = 6;
		if (isNaN(endHour) || endHour <= startHour) endHour = 23;
		var dayEvents = events.filter(function (event) { return overlapsDay(event, day); });
		var hours = endHour - startHour;
		var today = parseLocal((this.config.today || ymd(new Date())) + ' 12:00:00') || new Date();
		var grid = el('div', { className: 'calplugin-week calplugin-dayview' });
		grid.style.setProperty('--calplugin-hours', String(hours));
		grid.appendChild(el('div', { className: 'calplugin-week-head' }));
		grid.appendChild(el('div', {
			className: 'calplugin-week-head' + (sameDay(day, today) ? ' is-today' : ''),
		}, [
			el('span', { className: 'calplugin-week-dow', text: this.formatDay(day, { weekday: 'long' }) }),
		]));
		if (dayEvents.some(function (event) { return event.allDay; })) {
			grid.appendChild(el('div', { className: 'calplugin-allday-label', text: this.strings.allDay || 'All day' }));
			var allday = el('div', { className: 'calplugin-allday' });
			dayEvents.filter(function (event) { return event.allDay; }).forEach(function (event) {
				allday.appendChild(el('button', {
					type: 'button',
					className: 'calplugin-pill',
					style: { background: event.color || self.config.accent },
					text: event.title,
					onClick: function () { self.open(event); },
				}));
			});
			grid.appendChild(allday);
		}
		var labels = el('div', { className: 'calplugin-gutter' });
		for (var h = startHour; h < endHour; h++) {
			labels.appendChild(el('div', { className: 'calplugin-hour-label', style: { height: '48px' }, text: h === startHour ? '' : this.formatTime(new Date(2026, 0, 1, h, 0, 0)) }));
		}
		var nowDay = new Date();
		if (sameDay(day, nowDay)) {
			var nowDayMin = nowDay.getHours() * 60 + nowDay.getMinutes();
			if (nowDayMin >= startHour * 60 && nowDayMin <= endHour * 60) {
				labels.appendChild(el('div', {
					className: 'calplugin-now-label is-gutter',
					style: { top: (((nowDayMin - startHour * 60) / (hours * 60)) * 100) + '%' },
					text: this.formatTime(nowDay),
				}));
			}
		}
		grid.appendChild(labels);
		var col = el('div', { className: 'calplugin-col' });
		var now = new Date();
		if (sameDay(day, now)) {
			var nowMin = now.getHours() * 60 + now.getMinutes();
			if (nowMin >= startHour * 60 && nowMin <= endHour * 60) {
				col.appendChild(el('div', {
					className: 'calplugin-now',
					style: { top: (((nowMin - startHour * 60) / (hours * 60)) * 100) + '%' },
				}));
			}
		}
		dayEvents.filter(function (event) { return !event.allDay; }).forEach(function (event) {
			var dayStart = startOfDay(day);
			var dayEnd = addDays(dayStart, 1);
			var evStart = event._start < dayStart ? dayStart : event._start;
			var evEnd = (event._end || event._start) > dayEnd ? dayEnd : (event._end || event._start);
			var startMin = evStart.getHours() * 60 + evStart.getMinutes();
			var endMin = evEnd.getHours() * 60 + evEnd.getMinutes();
			if (evEnd.getTime() === dayEnd.getTime()) endMin = 24 * 60;
			var topMin = Math.max(startMin, startHour * 60);
			var botMin = Math.min(Math.max(endMin, topMin + 30), endHour * 60);
			if (botMin <= startHour * 60 || topMin >= endHour * 60) return;
			col.appendChild(el('button', {
				type: 'button',
				className: 'calplugin-timed',
				style: {
					top: (((topMin - startHour * 60) / (hours * 60)) * 100) + '%',
					height: Math.max(((botMin - topMin) / (hours * 60)) * 100, 8) + '%',
					background: event.color || self.config.accent,
				},
				onClick: function () { self.open(event); },
			}, [
				el('span', { className: 'calplugin-timed-time', text: self.formatTime(event._start) }),
				el('span', { className: 'calplugin-timed-title', text: event.title }),
			]));
		});
		grid.appendChild(col);
		return el('div', { className: 'calplugin-week-scroll' }, [grid]);
	};

	Calendar.prototype.open = function (event) {
		if (this.config.clickAction === 'none') {
			return;
		}
		if (this.config.clickAction === 'link' && event && event.link) {
			window.open(event.link, '_blank', 'noopener');
			return;
		}
		this.active = event;
		if (this.config.directLink !== false && event && event.occurrenceId) {
			history.replaceState(null, '', '#calplugin-event-' + event.occurrenceId);
		}
		if (this.config.analyticsId && typeof window.gtag === 'function') {
			window.gtag('event', 'view_event', { event_category: 'calendar', event_label: event.title || '' });
		}
		this.render();
	};

	Calendar.prototype.close = function () {
		this.active = null;
		if (location.hash.indexOf('#calplugin-event-') === 0) {
			history.replaceState(null, '', location.pathname + location.search);
		}
		this.render();
	};

	Calendar.prototype.openFromHash = function () {
		var hash = location.hash || '';
		if (hash.indexOf('#calplugin-event-') !== 0 || !this.events.length) {
			return;
		}
		var id = hash.replace('#calplugin-event-', '');
		var match = this.events.filter(function (event) {
			return String(event.occurrenceId) === id || String(event.id) === id;
		})[0];
		if (match) {
			this.active = match;
			this.render();
		}
	};

	Calendar.prototype.onKey = function (event) {
		if (event.key === 'Escape' && this.active) {
			this.close();
		}
	};

	Calendar.prototype.whenPopup = function (event) {
		if (!event || !event._start) {
			return '';
		}
		var label = this.formatDay(event._start, { weekday: 'long', month: 'long', day: 'numeric' });
		if (event.allDay) {
			return label + ' · ' + (this.strings.allDay || 'All day');
		}
		return label + ' ' + this.formatTime(event._start);
	};

	Calendar.prototype.placeTiles = function (map, lat, lon) {
		var zoom = 15;
		var scale = Math.pow(2, zoom);
		var x = ((lon + 180) / 360) * scale;
		var sin = Math.sin((lat * Math.PI) / 180);
		var y = (0.5 - Math.log((1 + sin) / (1 - sin)) / (4 * Math.PI)) * scale;
		var originX = Math.floor(x) - 1;
		var originY = Math.floor(y) - 1;
		var width = map.clientWidth || 560;
		var height = map.clientHeight || 240;
		Array.prototype.forEach.call(map.querySelectorAll('img'), function (img, index) {
			var col = index % 3;
			var row = Math.floor(index / 3);
			img.style.left = ((col * 256) - ((x - originX) * 256) + (width / 2)) + 'px';
			img.style.top = ((row * 256) - ((y - originY) * 256) + (height / 2)) + 'px';
		});
	};

	Calendar.prototype.tileMap = function (lat, lon, label) {
		var zoom = 15;
		var scale = Math.pow(2, zoom);
		var x = ((lon + 180) / 360) * scale;
		var originX = Math.floor(x) - 1;
		var sin = Math.sin((lat * Math.PI) / 180);
		var y = (0.5 - Math.log((1 + sin) / (1 - sin)) / (4 * Math.PI)) * scale;
		var originY = Math.floor(y) - 1;
		var map = el('div', { className: 'calplugin-tilemap', role: 'img', 'aria-label': label || 'Map' });
		for (var row = 0; row < 3; row++) {
			for (var col = 0; col < 3; col++) {
				map.appendChild(el('img', {
					src: 'https://tile.openstreetmap.org/' + zoom + '/' + (originX + col) + '/' + (originY + row) + '.png',
					alt: '',
				}));
			}
		}
		map.appendChild(el('span', { className: 'calplugin-tilepin', 'aria-hidden': 'true' }));
		map.appendChild(el('a', {
			className: 'calplugin-tilecredit',
			href: 'https://www.openstreetmap.org/copyright',
			target: '_blank',
			rel: 'noopener noreferrer',
			text: '© OpenStreetMap',
		}));
		return map;
	};

	Calendar.prototype.fillMap = function (event) {
		var self = this;
		if (!event || !(event.place || event.location) || this.config.popupMap === false || !this.show('showMap') || !this.config.geocodeUrl) {
			return;
		}
		var slot = this.shell.querySelector('[data-calplugin-map]');
		if (!slot) {
			return;
		}
		var paint = function (geo) {
			if (!geo || self.active !== event) {
				return;
			}
			var live = self.shell.querySelector('[data-calplugin-map]');
			if (!live) {
				return;
			}
			live.innerHTML = '';
			if (self.config.mapsKey) {
				live.appendChild(el('iframe', {
					className: 'calplugin-map-frame',
					title: event.location || 'Map',
					src: 'https://www.google.com/maps/embed/v1/place?key=' + encodeURIComponent(self.config.mapsKey) + '&q=' + encodeURIComponent(geo.lat + ',' + geo.lon),
					loading: 'lazy',
					referrerpolicy: 'no-referrer-when-downgrade',
				}));
				return;
			}
			var map = self.tileMap(geo.lat, geo.lon, event.location);
			live.appendChild(map);
			self.placeTiles(map, geo.lat, geo.lon);
		};
		if (event.lat && event.lon) {
			event._geo = { lat: Number(event.lat), lon: Number(event.lon) };
			paint(event._geo);
			return;
		}
		if (event._geo) {
			paint(event._geo);
			return;
		}
		fetch(this.config.geocodeUrl + (this.config.geocodeUrl.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(event.place || event.location), { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					throw new Error('geocode');
				}
				return response.json();
			})
			.then(function (geo) {
				if (geo && geo.lat && geo.lon) {
					event._geo = geo;
					paint(geo);
				}
			})
			.catch(function () {});
	};

	Calendar.prototype.mapsUrl = function (event) {
		if (event.locationUrl) {
			return event.locationUrl;
		}
		if (!event.location) {
			return '';
		}
		return 'https://www.openstreetmap.org/search?query=' + encodeURIComponent(event.location);
	};

	Calendar.prototype.googleUrl = function (event) {
		var start = event.allDay ? ymd(event._start).replace(/-/g, '') : (event.startUtc || '').replace(/[-:]/g, '').replace('.000', '');
		var endDate = event._end || event._start;
		var end = event.allDay ? ymd(addDays(startOfDay(endDate), 1)).replace(/-/g, '') : (event.endUtc || '').replace(/[-:]/g, '');
		var params = [
			'action=TEMPLATE',
			'text=' + encodeURIComponent(event.title),
			'dates=' + encodeURIComponent(start + '/' + end),
		];
		if (event.location) {
			params.push('location=' + encodeURIComponent(event.location));
		}
		if (event.excerpt) {
			params.push('details=' + encodeURIComponent(event.excerpt));
		}
		return 'https://calendar.google.com/calendar/render?' + params.join('&');
	};

	Calendar.prototype.renderDialog = function (event) {
		var self = this;
		var media = el('div', { className: 'calplugin-dialog-media' });
		if (this.config.popupImage !== false && event.image) {
			media.appendChild(el('img', { src: event.image, alt: event.title }));
		} else if (this.config.popupImage !== false && event.videoUrl) {
			media.appendChild(el('iframe', { className: 'calplugin-map-frame', src: event.videoUrl, title: event.title, allowfullscreen: true }));
		}
		var facts = el('div', { className: 'calplugin-facts' }, [
			this.config.popupWhen === false ? null : el('div', { className: 'calplugin-fact' }, [
				el('h3', {}, [
					el('span', { className: 'calplugin-fact-icon', 'aria-hidden': 'true', html: '<svg viewBox="0 0 16 16" width="13" height="13"><circle cx="8" cy="8" r="6.2" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M8 4.6V8l2.4 1.5" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>' }),
					el('span', { text: this.strings.when || 'When' }),
				]),
				el('p', { text: this.whenPopup(event) }),
				this.config.addToCalendar ? el('a', { className: 'calplugin-textlink', href: this.googleUrl(event), target: '_blank', rel: 'noopener noreferrer', text: this.strings.addCalendar || 'Add to Calendar' }) : null,
			]),
			this.config.popupVenue === false ? null : el('div', { className: 'calplugin-fact' }, [
				el('h3', {}, [
					el('span', { className: 'calplugin-fact-icon', 'aria-hidden': 'true', html: '<svg viewBox="0 0 16 16" width="13" height="13"><path d="M8 14s4.5-4.1 4.5-7.1A4.5 4.5 0 0 0 3.5 6.9C3.5 9.9 8 14 8 14z" fill="none" stroke="currentColor" stroke-width="1.4"/><circle cx="8" cy="6.8" r="1.5" fill="currentColor"/></svg>' }),
					el('span', { text: this.strings.where || 'Where' }),
				]),
				el('p', { text: event.location || '—' }),
				event.address ? el('p', { text: event.address }) : null,
				this.mapsUrl(event) ? el('a', { className: 'calplugin-textlink', href: this.mapsUrl(event), target: '_blank', rel: 'noopener noreferrer', text: this.strings.directions || 'Get Directions' }) : null,
			]),
		]);

		var map = null;
		if (this.config.popupMap !== false && this.show('showMap') && (event.place || event.location)) {
			map = el('div', { className: 'calplugin-map', 'data-calplugin-map': '1' }, [
				el('div', { className: 'calplugin-map-panel', text: event.place || event.location }),
			]);
		}

		var share = null;
		if (this.config.share && this.config.popupShare !== false) {
			share = el('div', {}, [
				el('div', { className: 'calplugin-share-label', text: this.strings.shareLabel || 'Share' }),
				el('div', { className: 'calplugin-share' }, [
					el('button', {
						type: 'button',
						className: 'calplugin-btn',
						onClick: function (e) {
							var url = location.href;
							if (navigator.clipboard && navigator.clipboard.writeText) {
								navigator.clipboard.writeText(url);
							}
							e.currentTarget.querySelector('span:last-child').textContent = self.strings.copied || 'Link copied';
						},
					}, [
						el('span', { className: 'calplugin-share-icon', 'aria-hidden': 'true', html: '<svg viewBox="0 0 16 16" width="14" height="14"><path fill="currentColor" d="M6.2 9.8a2.5 2.5 0 0 1 0-3.5l2-2a2.5 2.5 0 1 1 3.5 3.5l-.7.7-.9-.9.7-.7a1.2 1.2 0 1 0-1.7-1.7l-2 2a1.2 1.2 0 0 0 0 1.7zm3.6-3.6a2.5 2.5 0 0 1 0 3.5l-2 2a2.5 2.5 0 1 1-3.5-3.5l.7-.7.9.9-.7.7a1.2 1.2 0 1 0 1.7 1.7l2-2a1.2 1.2 0 0 0 0-1.7z"/></svg>' }),
						el('span', { text: this.strings.copyLink || 'Copy Link' }),
					]),
					el('a', {
						className: 'calplugin-btn',
						href: 'mailto:?subject=' + encodeURIComponent(event.title) + '&body=' + encodeURIComponent(location.href),
					}, [
						el('span', { className: 'calplugin-share-icon', 'aria-hidden': 'true', html: '<svg viewBox="0 0 16 16" width="14" height="14"><path fill="currentColor" d="M2 3.5h12v9H2zm1.2 1.2 4.8 3.4 4.8-3.4H3.2zM3.2 11.3h9.6V6.2L8 9.5 3.2 6.2z"/></svg>' }),
						el('span', { text: this.strings.email || 'Invite via Email' }),
					]),
				]),
			]);
		}

		var dialog = el('div', { className: 'calplugin-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-label': event.title }, [
			el('button', { type: 'button', className: 'calplugin-close', 'aria-label': this.strings.close || 'Close', text: '×', onClick: function () { self.close(); } }),
			el('div', { className: 'calplugin-dialog-head' }, [
				this.config.popupType !== false && event.type ? el('div', { className: 'calplugin-kicker', text: event.type.name }) : null,
				el('h2', { text: event.title }),
			]),
			this.config.popupImage !== false && (event.image || event.videoUrl) ? media : null,
			el('div', { className: 'calplugin-dialog-body' }, [
				this.config.popupVenue !== false && event.location ? el('p', { className: 'calplugin-dialog-venue', text: event.location }) : null,
				this.config.popupVenue !== false && event.address ? el('p', { className: 'calplugin-meta', text: event.address }) : null,
				this.config.popupTags !== false && event.tags && event.tags.length ? el('p', { className: 'calplugin-meta', text: event.tags.join(', ') }) : null,
				this.config.popupHost !== false && event.host ? el('p', { className: 'calplugin-meta', text: event.host }) : null,
				this.config.popupDescription !== false && event.description ? el('div', { className: 'calplugin-desc', html: event.description }) : null,
				this.config.popupButton !== false ? this.eventButton(event) : null,
				facts,
				map,
				share,
			]),
		]);

		return el('div', {
			className: 'calplugin-overlay',
			onClick: function (e) {
				if (e.target.classList.contains('calplugin-overlay')) {
					self.close();
				}
			},
		}, [dialog]);
	};

	function boot() {
		var nodes = document.querySelectorAll('.calplugin[data-calplugin]');
		Array.prototype.forEach.call(nodes, function (node) {
			if (node.getAttribute('data-calplugin-ready')) {
				return;
			}
			var config;
			try {
				config = JSON.parse(node.getAttribute('data-calplugin'));
			} catch (e) {
				return;
			}
			node.setAttribute('data-calplugin-ready', '1');
			var calendar = new Calendar(node, config);
			calendar.mount();
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
