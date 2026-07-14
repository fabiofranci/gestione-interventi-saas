import { Calendar } from '@fullcalendar/core';
import interactionPlugin from '@fullcalendar/interaction';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import listPlugin from '@fullcalendar/list';
import itLocale from '@fullcalendar/core/locales/it';
import '../css/intervention-calendar.css';

const instances = new Map();

export const resolveInitialView = (width = window.innerWidth) => width < 768 ? 'listWeek' : 'dayGridMonth';

export const formatTeamLabel = (size) => `${Number(size) || 0} ${Number(size) === 1 ? 'operatore' : 'operatori'}`;

export const buildEventSourceParams = (root) => Object.fromEntries(
    [...root.querySelectorAll('[data-calendar-filter]')]
        .map((field) => [field.dataset.calendarFilter, field.value])
        .filter(([, value]) => value !== ''),
);

export const normalizeCalendarError = (error) => {
    if (error?.message) return error.message;
    return 'Impossibile caricare il calendario. Riprova tra poco.';
};

const text = (tag, value, className) => {
    const node = document.createElement(tag);
    node.textContent = value ?? '';
    if (className) node.className = className;
    return node;
};

const eventContent = ({ event, view, timeText }) => {
    const props = event.extendedProps;
    const wrapper = text('div', '', 'gi-event-content');
    const top = text('div', '', 'gi-event-topline');
    top.append(text('span', timeText, 'gi-event-time'), text('span', props.status_label, 'gi-event-status'));
    if (props.is_recurring) top.prepend(text('span', props.is_recurrence_exception ? '↻ Eccezione' : '↻ Ricorrente', props.is_recurrence_exception ? 'gi-event-recurrence is-exception' : 'gi-event-recurrence'));
    wrapper.append(top, text('strong', event.title, 'gi-event-title'), text('span', props.site_name, 'gi-event-site'));
    if (view.type !== 'dayGridMonth') {
        wrapper.append(text('span', `${props.client_name} · ${props.leader_name || 'Senza caposquadra'}`, 'gi-event-meta'));
    }
    wrapper.append(text('span', formatTeamLabel(props.team_size), 'gi-event-team'));
    if (props.overlap_warning) wrapper.append(text('span', 'Sovrapposizione', 'gi-event-warning'));
    return { domNodes: [wrapper] };
};

const showPopover = (root, event, jsEvent) => {
    const popover = root.querySelector('[data-calendar-popover]');
    const props = event.extendedProps;
    popover.replaceChildren();
    popover.append(
        text('strong', event.title),
        text('span', `${props.client_name} · ${props.site_name}`),
        text('span', props.address || 'Indirizzo non disponibile'),
        text('span', `${event.start?.toLocaleString('it-IT')} – ${event.end?.toLocaleString('it-IT')}`),
        text('span', `Stato: ${props.status_label}`),
        text('span', `Caposquadra: ${props.leader_name || 'Non assegnato'}`),
        text('span', `Squadra: ${props.team_summary || 'Non assegnata'}`),
    );
    if (props.is_recurring) {
        popover.append(text('span', `Serie: ${props.recurring_series_title} · ${props.recurrence_frequency}`));
    }
    if (props.is_recurrence_exception) {
        popover.append(text('strong', `Eccezione: ${props.recurrence_exception_reason || 'Modifica della singola occorrenza'}`, 'gi-popover-recurrence-exception'));
    }
    if (props.overlap_warning) popover.append(text('strong', 'Attenzione: sovrapposizione squadra.', 'gi-popover-warning'));
    if (props.notes) popover.append(text('span', props.notes));
    if (window.innerWidth < 768) {
        const link = text('a', 'Apri intervento', 'gi-popover-link');
        link.href = event.url;
        popover.append(link);
        popover.style.pointerEvents = 'auto';
    } else {
        popover.style.pointerEvents = 'none';
    }
    popover.hidden = false;
    const rect = root.getBoundingClientRect();
    const x = Math.min((jsEvent?.clientX ?? rect.left + 20) - rect.left, rect.width - 320);
    const y = (jsEvent?.clientY ?? rect.top + 80) - rect.top + 12;
    popover.style.left = `${Math.max(8, x)}px`;
    popover.style.top = `${Math.max(8, y)}px`;
};

const requestSchedule = async (root, config, info, confirmOverlap = false) => {
    const url = config.updateUrlTemplate.replace('__PUBLIC_ID__', encodeURIComponent(info.event.id));
    const response = await fetch(url, {
        method: 'PATCH',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: JSON.stringify({
            starts_at: info.event.start?.toISOString(),
            ends_at: info.event.end?.toISOString(),
            confirm_overlap: confirmOverlap,
        }),
    });
    const payload = await response.json().catch(() => ({}));
    if (response.status === 409 && payload.code === 'overlap_confirmation_required') {
        const details = (payload.overlaps ?? []).map((item) => `• ${item.title}: ${(item.operators ?? []).join(', ')}`).join('\n');
        if (window.confirm(`${payload.message}\n\n${details}\n\nVuoi procedere comunque?`)) {
            return requestSchedule(root, config, info, true);
        }
        throw new Error('Spostamento annullato.');
    }
    if (!response.ok) {
        const validation = Object.values(payload.errors ?? {}).flat()[0];
        throw new Error(validation || payload.message || 'Aggiornamento non riuscito.');
    }
    return payload;
};

const reschedule = async (root, config, info) => {
    if (!window.confirm('Confermi lo spostamento dell’intervento?')) {
        info.revert();
        return;
    }
    try {
        const payload = await requestSchedule(root, config, info);
        const message = root.querySelector('[data-calendar-message]');
        message.textContent = payload.message;
        message.hidden = false;
        instances.get(root)?.refetchEvents();
    } catch (error) {
        info.revert();
        const errorNode = root.querySelector('[data-calendar-error]');
        errorNode.textContent = normalizeCalendarError(error);
        errorNode.hidden = false;
    }
};

export const buildCalendarOptions = (root, config) => ({
    plugins: [interactionPlugin, dayGridPlugin, timeGridPlugin, listPlugin],
    locale: itLocale,
    firstDay: 1,
    initialView: resolveInitialView(),
    headerToolbar: window.innerWidth < 768
        ? { left: 'prev,next today', center: 'title', right: 'listWeek,timeGridDay' }
        : { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek' },
    buttonText: { today: 'Oggi', month: 'Mese', week: 'Settimana', day: 'Giorno', list: 'Elenco' },
    nowIndicator: true,
    selectable: true,
    selectMirror: true,
    editable: true,
    eventStartEditable: true,
    eventDurationEditable: true,
    navLinks: true,
    dayMaxEvents: true,
    height: 'auto',
    contentHeight: 'auto',
    slotMinTime: '06:00:00',
    slotMaxTime: '22:00:00',
    eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
    slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
    events: async (fetchInfo, success, failure) => {
        const loading = root.querySelector('[data-calendar-loading]');
        const empty = root.querySelector('[data-calendar-empty]');
        const errorNode = root.querySelector('[data-calendar-error]');
        loading.hidden = false;
        errorNode.hidden = true;
        const query = new URLSearchParams({ start: fetchInfo.startStr, end: fetchInfo.endStr, ...buildEventSourceParams(root) });
        try {
            const response = await fetch(`${config.feedUrl}?${query}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const payload = await response.json();
            if (!response.ok) throw new Error(Object.values(payload.errors ?? {}).flat()[0] || payload.message);
            empty.hidden = payload.length !== 0;
            success(payload);
        } catch (error) {
            errorNode.textContent = normalizeCalendarError(error);
            errorNode.hidden = false;
            failure(error);
        } finally {
            loading.hidden = true;
        }
    },
    eventContent,
    eventDidMount: ({ el, event }) => {
        el.tabIndex = 0;
        el.setAttribute('aria-label', `${event.title}, ${event.extendedProps.site_name}, ${event.extendedProps.status_label}`);
        el.title = `${event.title} · ${event.extendedProps.site_name}${event.extendedProps.is_recurring ? ` · Serie: ${event.extendedProps.recurring_series_title}` : ''}${event.extendedProps.is_recurrence_exception ? ` · Eccezione: ${event.extendedProps.recurrence_exception_reason || 'sì'}` : ''}`;
    },
    eventClick: (info) => {
        info.jsEvent.preventDefault();
        if (info.jsEvent.ctrlKey || info.jsEvent.metaKey) window.open(info.event.url, '_blank', 'noopener');
        else if (window.innerWidth < 768) showPopover(root, info.event, info.jsEvent);
        else window.location.assign(info.event.url);
    },
    eventMouseEnter: ({ event, jsEvent }) => showPopover(root, event, jsEvent),
    eventMouseLeave: () => { root.querySelector('[data-calendar-popover]').hidden = true; },
    select: (info) => {
        const url = new URL(config.createUrl, window.location.origin);
        url.searchParams.set('calendar_start', info.startStr);
        url.searchParams.set('calendar_end', info.endStr);
        window.location.assign(url);
    },
    eventDrop: (info) => reschedule(root, config, info),
    eventResize: (info) => reschedule(root, config, info),
});

const initialize = (root) => {
    if (instances.has(root)) return;
    const config = JSON.parse(root.dataset.calendarConfig);
    const calendar = new Calendar(root.querySelector('[data-calendar-container]'), buildCalendarOptions(root, config));
    root.querySelectorAll('[data-calendar-filter]').forEach((field) => field.addEventListener('change', () => {
        root.querySelector('[data-filter-indicator]').hidden = Object.keys(buildEventSourceParams(root)).length === 0;
        calendar.refetchEvents();
    }));
    root.querySelector('[data-reset-calendar-filters]').addEventListener('click', () => {
        root.querySelectorAll('[data-calendar-filter]').forEach((field) => { field.value = ''; });
        root.querySelector('[data-filter-indicator]').hidden = true;
        calendar.refetchEvents();
    });
    calendar.render();
    instances.set(root, calendar);
};

const initializeAll = () => document.querySelectorAll('[data-intervention-calendar]').forEach(initialize);
const destroyAll = () => {
    instances.forEach((calendar) => calendar.destroy());
    instances.clear();
};

document.addEventListener('DOMContentLoaded', initializeAll);
document.addEventListener('livewire:navigated', initializeAll);
document.addEventListener('livewire:navigating', destroyAll);
