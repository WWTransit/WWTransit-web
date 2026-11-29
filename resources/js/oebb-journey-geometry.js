function hasDetailedPolyline(polyline) {
    return polyline?.type === 'FeatureCollection'
        && Array.isArray(polyline.features)
        && polyline.features.length > 2
        && polyline.features.every((feature) => {
            const point = feature?.geometry?.coordinates;

            return feature?.geometry?.type === 'Point' && Array.isArray(point)
                && Number.isFinite(point[0]) && Math.abs(point[0]) <= 180
                && Number.isFinite(point[1]) && Math.abs(point[1]) <= 90;
        });
}

function stationIds(station) {
    return [station?.id, station?.station?.id].filter((id) => typeof id === 'string' && id !== '');
}

export function clipTripPolyline(trip, leg) {
    if (!hasDetailedPolyline(trip?.polyline)) {
        return null;
    }

    const features = trip.polyline.features;
    const findStation = (station) => {
        const ids = stationIds(station);

        return features.flatMap((feature, index) =>
            stationIds(feature.properties).some((id) => ids.includes(id)) ? [index] : []);
    };
    const origins = findStation(leg.origin);
    const destinations = findStation(leg.destination);

    if (origins.length !== 1 || destinations.length !== 1 || origins[0] >= destinations[0]) {
        return null;
    }

    const polyline = { type: 'FeatureCollection', features: features.slice(origins[0], destinations[0] + 1) };

    return hasDetailedPolyline(polyline) ? polyline : null;
}

export async function enrichJourneyGeometry(hafas, journey) {
    if (!Array.isArray(journey?.legs)) {
        return journey;
    }

    const requests = new Map();
    const legs = await Promise.all(journey.legs.map(async (leg) => {
        if (!leg || leg.walking || hasDetailedPolyline(leg.polyline)
            || typeof leg.tripId !== 'string' || !leg.tripId || typeof leg.line?.name !== 'string') {
            return leg;
        }

        try {
            if (!requests.has(leg.tripId)) {
                requests.set(leg.tripId, fetchTripGeometry(hafas, leg));
            }

            const polyline = clipTripPolyline(await requests.get(leg.tripId), leg);

            return polyline ? { ...leg, polyline } : leg;
        } catch {
            return leg;
        }
    }));

    return { ...journey, legs };
}

async function fetchTripGeometry(hafas, leg) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 6000);

    try {
        return await hafas.trip(leg.tripId, leg.line.name, {
            polyline: true, stopovers: false, remarks: false, signal: controller.signal,
        });
    } finally {
        clearTimeout(timeout);
    }
}
