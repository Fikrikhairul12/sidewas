function periodTrips(trips, semester) {
    return semester ? trips.filter(trip => trip.semester === semester) : trips;
}

function officeTotals(offices) {
    return {
        regional: offices.filter(office => office.type === 'kw').length,
        branch: offices.filter(office => office.type === 'kc').length,
    };
}

export function summarizeMonev(archive, semester = 0) {
    const months = Array.from({ length: 12 }, () => []);
    for (const trip of archive.trips) {
        months[Number(trip.date.slice(5, 7)) - 1].push(trip);
    }

    const trips = periodTrips(archive.trips, semester);
    const visited = new Set(trips.flatMap(trip => trip.officeIds));
    const offices = officeTotals(archive.offices.filter(office => visited.has(office.id)));
    const complete = trips.filter(trip => trip.reportComplete).length;

    return {
        trips, months, offices, complete,
        inProgress: trips.length - complete,
        percentage: trips.length ? Math.round(100 * complete / trips.length) : 0,
    };
}

export function summarizeMonevMember(archive, memberId, semester = 0) {
    const memberTrips = archive.trips.filter(trip => trip.memberIds.includes(memberId));
    const trips = periodTrips(memberTrips, semester);
    const history = new Map();
    for (const trip of trips) {
        for (const id of trip.officeIds) {
            if (!history.has(id)) history.set(id, new Map());
            const dates = history.get(id);
            if (!dates.has(trip.date)) dates.set(trip.date, trip.dateLabel);
        }
    }

    const offices = archive.offices
        .filter(office => history.has(office.id))
        .map(office => ({
            ...office,
            dates: [...history.get(office.id)].sort(([a], [b]) => a.localeCompare(b)),
        }))
        .sort((a, b) => a.dates[0][0].localeCompare(b.dates[0][0]) || a.name.localeCompare(b.name, 'id'));

    const together = trips.filter(trip => monevCompanions(archive, memberId, trip).length > 0).length;

    return {
        trips, offices, together,
        ...officeTotals(offices),
        periodCounts: [memberTrips.length, periodTrips(memberTrips, 1).length, periodTrips(memberTrips, 2).length],
    };
}

export function monevCompanions(archive, memberId, trip) {
    const companions = new Set(trip.memberIds);
    for (const other of archive.trips) {
        if (other.date === trip.date && other.officeIds.some(id => trip.officeIds.includes(id))) {
            other.memberIds.forEach(id => companions.add(id));
        }
    }
    companions.delete(memberId);
    return [...companions];
}

export function indexVisitedOffices(trips, offices) {
    const visited = new Map();
    for (const trip of trips) {
        for (const id of trip.officeIds) {
            if (!visited.has(id)) visited.set(id, { ...offices.get(id), trips: [], dates: new Map(), memberIds: new Set() });
            const entry = visited.get(id);
            entry.trips.push(trip);
            if (!entry.dates.has(trip.date)) entry.dates.set(trip.date, trip.dateLabel);
            trip.memberIds.forEach(memberId => entry.memberIds.add(memberId));
        }
    }
    return [...visited.values()].map(office => ({
        ...office,
        dates: [...office.dates].sort(([a], [b]) => a.localeCompare(b)),
    }));
}

export function compareOfficeHistory(a, b) {
    const firstDate = office => [...office.dates][0]?.[0] || '';
    return firstDate(a).localeCompare(firstDate(b)) || a.name.localeCompare(b.name, 'id');
}

export function normalizeMonevName(input) {
    return input.toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '').replace(/[^a-z0-9]+/g, ' ').trim();
}
