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
		this.page = 1;
		this.active = null;
		this.loading = true;
		this.error = '';
		this.root.style.setProperty('--calplugin-accent', config.accent || '#0f6e6b');
		this.onKey = this.onKey.bind(this);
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
		return end && end !== start ? start + ' – ' + end : start;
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
		return this.view === 'list' || this.view === 'grid' || this.view === 'masonry';
	};

	Calendar.prototype.render = function () {
		var self = this;
		this.shell.innerHTML = '';

		if (this.config.showTitle !== false) {
			this.shell.appendChild(
				el('div', { className: 'calplugin-header' }, [
					el('h2', { className: 'calplugin-title', text: this.config.title || '' }),
				])
			);
		}

		var toolbar = el('div', { className: 'calplugin-toolbar' });
		if (!this.isAgendaView()) {
			toolbar.appendChild(el('div', { className: 'calplugin-nav' }, [
				el('button', { type: 'button', className: 'calplugin-iconbtn', 'aria-label': this.strings.previous || 'Previous', text: '‹', onClick: function () { self.shift(-1); } }),
				el('button', { type: 'button', className: 'calplugin-iconbtn', 'aria-label': this.strings.next || 'Next', text: '›', onClick: function () { self.shift(1); } }),
				el('button', { type: 'button', className: 'calplugin-btn', text: this.strings.today || 'Today', onClick: function () { self.goToday(); } }),
				el('div', { className: 'calplugin-period', text: this.periodLabel() }),
			]));
		}

		if (this.config.showSwitcher) {
			var views = el('div', { className: 'calplugin-views', role: 'tablist' });
			['month', 'week', 'list', 'grid', 'masonry'].forEach(function (view) {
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
		this.shell.appendChild(toolbar);

		if (this.config.showFilters) {
			this.shell.appendChild(this.renderFilters());
		}

		this.body = el('div', { className: 'calplugin-body' });
		this.shell.appendChild(this.body);
		this.renderBody();

		if (this.active) {
			this.shell.appendChild(this.renderDialog(this.active));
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

		var types = [['', this.strings.eventType || 'Event type']];
		this.events.forEach(function (event) {
			if (event.type && !types.some(function (row) { return row[0] === event.type.slug; })) {
				types.push([event.type.slug, event.type.name]);
			}
		});
		wrap.appendChild(this.select(this.strings.eventType || 'Event type', this.typeFilter, types, function (value) {
			self.typeFilter = value;
			self.page = 1;
			self.render();
		}));

		var locations = [['', this.strings.venue || this.strings.location || 'Venue']].concat(this.uniqueValues('location').map(function (value) { return [value, value]; }));
		wrap.appendChild(this.select(this.strings.venue || 'Venue', this.locationFilter, locations, function (value) {
			self.locationFilter = value;
			self.page = 1;
			self.render();
		}));

		var hosts = [['', this.strings.host || 'Host']].concat(this.uniqueValues('host').map(function (value) { return [value, value]; }));
		wrap.appendChild(this.select(this.strings.host || 'Host', this.hostFilter, hosts, function (value) {
			self.hostFilter = value;
			self.page = 1;
			self.render();
		}));
		return wrap;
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
		if (this.view === 'week') {
			var start = startOfWeek(this.cursor, Number(this.config.weekStartsOn) || 0);
			var end = addDays(start, 6);
			var startLabel = this.formatDay(start, { month: 'short', year: 'numeric' });
			var endLabel = this.formatDay(end, { month: 'short', year: 'numeric' });
			return startLabel === endLabel ? startLabel : this.formatDay(start, { month: 'short', year: 'numeric' }) + ' – ' + endLabel;
		}
		return this.formatDay(this.cursor, { month: 'long', year: 'numeric' });
	};

	Calendar.prototype.shift = function (direction) {
		if (this.view === 'week') {
			this.cursor = addDays(this.cursor, direction * 7);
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
		var monthStart = new Date(this.cursor.getFullYear(), this.cursor.getMonth(), 1);
		var monthEvents = events.filter(function (event) {
			var end = event._end || event._start;
			return end >= monthStart;
		});
		if (!monthEvents.length) {
			this.body.appendChild(el('div', { className: 'calplugin-empty', text: this.strings.noEvents || 'No events to show yet.' }));
			return;
		}
		if (this.view === 'grid' || this.view === 'masonry') {
			this.body.appendChild(this.renderGrid(monthEvents, this.view === 'masonry'));
		} else {
			this.body.appendChild(this.renderList(monthEvents));
		}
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
		wrap.appendChild(weekdays);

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
						el('span', { className: 'calplugin-pill-time', text: self.timeRange(event) }),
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
		if (isNaN(startHour)) startHour = 8;
		if (isNaN(endHour) || endHour <= startHour) endHour = startHour + 12;
		var weekEnd = addDays(start, 7);
		events.forEach(function (event) {
			if (event.allDay || !event._start) return;
			var end = event._end || event._start;
			if (end < start || event._start >= weekEnd) return;
			startHour = Math.min(startHour, event._start.getHours());
			var eventEndHour = end.getMinutes() > 0 ? end.getHours() + 1 : end.getHours();
			if (end.getHours() === 0 && end.getMinutes() === 0 && !sameDay(event._start, end)) {
				eventEndHour = 24;
			}
			endHour = Math.max(endHour, eventEndHour);
		});
		startHour = Math.max(0, startHour);
		endHour = Math.min(24, Math.max(startHour + 1, endHour));
		if (endHour < 24) {
			endHour += 1;
		}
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
				el('span', { className: 'calplugin-week-dow', text: this.formatDay(day, { weekday: 'short' }) }),
				el('span', { className: 'calplugin-week-dom', text: String(day.getDate()) }),
			]));
		}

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

		var labels = el('div');
		for (var h = startHour; h < endHour; h++) {
			var stamp = new Date(2026, 0, 1, h, 0, 0);
			labels.appendChild(el('div', { className: 'calplugin-hour-label', style: { height: '48px' }, text: this.formatTime(stamp) }));
		}
		grid.appendChild(labels);

		for (var c = 0; c < 7; c++) {
			(function (day) {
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

	Calendar.prototype.paginate = function (events) {
		var perPage = Math.max(1, Number(this.config.perPage) || 8);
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
		if (pages <= 1) {
			return null;
		}
		return el('div', { className: 'calplugin-pager' }, [
			el('button', { type: 'button', className: 'calplugin-btn', text: this.strings.previous || 'Previous', disabled: this.page <= 1, onClick: function () { self.page -= 1; self.render(); } }),
			el('span', { text: this.page + ' / ' + pages }),
			el('button', { type: 'button', className: 'calplugin-btn', text: this.strings.next || 'Next', disabled: this.page >= pages, onClick: function () { self.page += 1; self.render(); } }),
		]);
	};

	Calendar.prototype.dateBadge = function (event) {
		return el('div', { className: 'calplugin-datebadge' }, [
			el('span', { text: this.formatDay(event._start, { month: 'short' }) }),
			el('strong', { text: String(event._start.getDate()) }),
		]);
	};

	Calendar.prototype.eventColor = function (event) {
		return (event && event.color) || this.config.accent || '#1a73e8';
	};

	Calendar.prototype.renderList = function (events) {
		var self = this;
		var page = this.paginate(events);
		var list = el('div', { className: 'calplugin-list' });
		page.slice.forEach(function (event) {
			var details = [
				event.type ? el('div', { className: 'calplugin-kicker', text: event.type.name }) : null,
				el('span', { className: 'calplugin-rowtitle', text: event.title }),
				event.location ? el('div', { className: 'calplugin-meta', text: event.location }) : null,
				el('div', { className: 'calplugin-meta', text: self.timeRange(event) }),
				event.excerpt ? el('div', { className: 'calplugin-excerpt', text: event.excerpt }) : null,
			];
			var rowChildren = [
				event.thumb || event.image ? el('img', { className: 'calplugin-thumb', src: event.thumb || event.image, alt: event.title }) : el('div', { className: 'calplugin-thumb', 'aria-hidden': 'true' }),
				el('div', {}, details),
			];
			if (event.link) {
				rowChildren.push(el('a', {
					className: 'calplugin-cta',
					href: event.link,
					target: '_blank',
					rel: 'noopener noreferrer',
					text: event.buttonText || 'Details',
					onClick: function (e) { e.stopPropagation(); },
				}));
			}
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
			list.appendChild(el('div', { className: 'calplugin-list-item' }, [
				self.dateBadge(event),
				row,
			]));
		});
		var pager = this.renderPager(page.pages);
		if (pager) {
			list.appendChild(pager);
		}
		return list;
	};

	Calendar.prototype.renderGrid = function (events, masonry) {
		var self = this;
		var page = this.paginate(events);
		var grid = el('div', { className: masonry ? 'calplugin-masonry' : 'calplugin-grid' });
		page.slice.forEach(function (event) {
			var expanded = false;
			var excerptText = event.excerpt || '';
			var excerpt = el('div', { className: 'calplugin-excerpt', text: excerptText });
			var more = null;
			if (excerptText.length > 110) {
				excerpt.textContent = excerptText.slice(0, 110) + '…';
				more = el('button', {
					type: 'button',
					className: 'calplugin-showmore',
					text: self.strings.showMore || 'Show More',
					onClick: function (e) {
						e.stopPropagation();
						expanded = !expanded;
						excerpt.textContent = expanded ? excerptText : excerptText.slice(0, 110) + '…';
						more.textContent = expanded ? (self.strings.showLess || 'Show Less') : (self.strings.showMore || 'Show More');
					},
				});
			}
			var mediaChildren = [];
			if (event.image || event.thumb) {
				mediaChildren.push(el('img', { src: event.image || event.thumb, alt: event.title }));
			}
			mediaChildren.push(el('div', { className: 'calplugin-card-date' }, [
				el('span', { text: self.formatDay(event._start, { month: 'short' }) }),
				el('strong', { text: String(event._start.getDate()) }),
			]));
			var body = [
				event.type ? el('div', { className: 'calplugin-kicker', text: event.type.name }) : null,
				el('span', { className: 'calplugin-cardtitle', text: event.title }),
				event.location ? el('div', { className: 'calplugin-meta', text: event.location }) : null,
				el('div', { className: 'calplugin-meta', text: self.timeRange(event) }),
				event.excerpt ? excerpt : null,
			];
			var actionNodes = [more];
			if (event.link) {
				actionNodes.push(el('a', {
					className: 'calplugin-cta',
					href: event.link,
					target: '_blank',
					rel: 'noopener noreferrer',
					text: event.buttonText || 'Details',
					onClick: function (e) { e.stopPropagation(); },
				}));
			}
			if (more || event.link) {
				body.push(el('div', { className: 'calplugin-card-actions' }, actionNodes));
			}
			grid.appendChild(el('div', {
				className: 'calplugin-card',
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
			}, [
				el('div', { className: 'calplugin-card-media' }, mediaChildren),
				el('div', { className: 'calplugin-card-body' }, body),
			]));
		});
		var wrap = el('div');
		wrap.appendChild(grid);
		var pager = this.renderPager(page.pages);
		if (pager) {
			wrap.appendChild(pager);
		}
		return wrap;
	};

	Calendar.prototype.open = function (event) {
		this.active = event;
		if (event && event.occurrenceId) {
			history.replaceState(null, '', '#calplugin-event-' + event.occurrenceId);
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

	Calendar.prototype.mapsUrl = function (event) {
		if (event.locationUrl) {
			return event.locationUrl;
		}
		if (!event.location) {
			return '';
		}
		return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(event.location);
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
		if (event.image) {
			media.appendChild(el('img', { src: event.image, alt: event.title }));
		}
		var facts = el('div', { className: 'calplugin-facts' }, [
			el('div', { className: 'calplugin-fact' }, [
				el('h3', { text: this.strings.when || 'When' }),
				el('p', { text: this.whenLabel(event) }),
				this.config.addToCalendar ? el('a', { className: 'calplugin-textlink', href: this.googleUrl(event), target: '_blank', rel: 'noopener noreferrer', text: this.strings.addCalendar || 'Add to Calendar' }) : null,
			]),
			el('div', { className: 'calplugin-fact' }, [
				el('h3', { text: this.strings.where || 'Where' }),
				event.host ? el('p', { text: event.host }) : null,
				el('p', { text: event.location || '—' }),
				this.mapsUrl(event) ? el('a', { className: 'calplugin-textlink', href: this.mapsUrl(event), target: '_blank', rel: 'noopener noreferrer', text: this.strings.directions || 'Get Directions' }) : null,
			]),
		]);

		var map = null;
		if (event.location) {
			map = el('div', { className: 'calplugin-map-panel' }, [
				el('span', { text: event.location }),
				this.mapsUrl(event) ? el('a', { className: 'calplugin-textlink', href: this.mapsUrl(event), target: '_blank', rel: 'noopener noreferrer', text: this.strings.directions || 'Get Directions' }) : null,
			]);
		}

		var actions = el('div', { className: 'calplugin-dialog-actions' });
		if (event.link) {
			actions.appendChild(el('a', { className: 'calplugin-cta', href: event.link, target: '_blank', rel: 'noopener noreferrer', text: event.buttonText || 'Details' }));
		}
		if (this.config.addToCalendar && event.icsUrl) {
			actions.appendChild(el('a', { className: 'calplugin-btn', href: event.icsUrl, text: this.strings.ics || 'Download .ics' }));
		}

		var share = null;
		if (this.config.share) {
			share = el('div', {}, [
				el('div', { className: 'calplugin-share-label', text: this.strings.shareLabel || 'Share' }),
				el('div', { className: 'calplugin-share' }, [
					el('button', {
						type: 'button',
						className: 'calplugin-btn',
						text: this.strings.copyLink || 'Copy Link',
						onClick: function (e) {
							var url = location.href;
							if (navigator.clipboard && navigator.clipboard.writeText) {
								navigator.clipboard.writeText(url);
							}
							e.currentTarget.textContent = self.strings.copied || 'Link copied';
						},
					}),
					el('a', {
						className: 'calplugin-btn',
						href: 'mailto:?subject=' + encodeURIComponent(event.title) + '&body=' + encodeURIComponent(location.href),
						text: this.strings.email || 'Invite via Email',
					}),
				]),
			]);
		}

		var dialog = el('div', { className: 'calplugin-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-label': event.title }, [
			el('button', { type: 'button', className: 'calplugin-close', 'aria-label': this.strings.close || 'Close', text: '×', onClick: function () { self.close(); } }),
			el('div', { className: 'calplugin-dialog-head' }, [
				event.type ? el('div', { className: 'calplugin-kicker', text: event.type.name }) : null,
				el('h2', { text: event.title }),
			]),
			event.image ? media : null,
			el('div', { className: 'calplugin-dialog-body' }, [
				event.location ? el('p', { className: 'calplugin-meta', text: event.location }) : null,
				event.description ? el('div', { className: 'calplugin-desc', html: event.description }) : null,
				facts,
				map,
				event.tags && event.tags.length ? el('p', { className: 'calplugin-meta', text: event.tags.join(' · ') }) : null,
				actions,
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
