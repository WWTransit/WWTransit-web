export function isCoordinate(point) {
    return Array.isArray(point) && point.length === 2
        && Number.isFinite(point[0]) && Math.abs(point[0]) <= 90
        && Number.isFinite(point[1]) && Math.abs(point[1]) <= 180;
}

export function decodePolyline(geometry) {
    if (typeof geometry?.points !== 'string' || !Number.isInteger(geometry.precision)
        || geometry.precision < 0 || geometry.precision > 7) {
        throw new Error('Geen geldige routegeometrie beschikbaar.');
    }

    const encoded = geometry.points;
    const scale = 10 ** geometry.precision;
    const points = [];
    let index = 0;
    let latitude = 0;
    let longitude = 0;

    function readDifference() {
        let value = 0;
        let shift = 0;
        let byte;

        do {
            if (index >= encoded.length || shift > 35) {
                throw new Error('De routegeometrie is onvolledig.');
            }

            byte = encoded.charCodeAt(index++) - 63;

            if (byte < 0 || byte > 63) {
                throw new Error('De routegeometrie bevat ongeldige tekens.');
            }

            value += (byte & 31) * 2 ** shift;
            shift += 5;
        } while (byte >= 32);

        return value % 2 === 1 ? -(value + 1) / 2 : value / 2;
    }

    while (index < encoded.length) {
        latitude += readDifference();
        longitude += readDifference();
        const point = [latitude / scale, longitude / scale];

        if (!isCoordinate(point)) {
            throw new Error('De routegeometrie bevat ongeldige coördinaten.');
        }

        points.push(point);
    }

    if (points.length < 2) {
        throw new Error('Er zijn onvoldoende routepunten beschikbaar.');
    }

    return points;
}

function pointAt(points, position) {
    const index = Math.floor(position);
    const fraction = position - index;
    const start = points[index];
    const end = points[Math.min(index + 1, points.length - 1)];

    return [start[0] + fraction * (end[0] - start[0]), start[1] + fraction * (end[1] - start[1])];
}

export function locateStops(points, stops) {
    if (stops.length < 2) {
        throw new Error('Er zijn onvoldoende haltes om een traject te kiezen.');
    }

    const positions = [];

    for (const [stopIndex, stop] of stops.entries()) {
        if (!isCoordinate(stop.coordinates)) {
            throw new Error('Niet alle haltes hebben geldige kaartcoördinaten.');
        }

        const [latitude, longitude] = stop.coordinates;
        const longitudeScale = Math.cos(latitude * Math.PI / 180);
        const previous = positions.at(-1) ?? 0;
        let nearest = null;
        let bestDistance = Infinity;

        for (let index = Math.floor(previous); index < points.length - 1; index++) {
            const start = points[index];
            const end = points[index + 1];
            const x = (end[1] - start[1]) * longitudeScale;
            const y = end[0] - start[0];
            const lengthSquared = x * x + y * y;
            const projection = lengthSquared === 0 ? 0
                : ((longitude - start[1]) * longitudeScale * x + (latitude - start[0]) * y) / lengthSquared;
            const fraction = Math.max(previous - index, 0, Math.min(1, projection));
            let position = index + fraction;

            if (stopIndex === 0) {
                if (index !== 0) {
                    continue;
                }

                position = 0;
            } else if (stopIndex === stops.length - 1) {
                if (index !== points.length - 2) {
                    continue;
                }

                position = points.length - 1;
            }

            const point = pointAt(points, position);
            const distance = ((point[1] - longitude) * longitudeScale) ** 2 + (point[0] - latitude) ** 2;

            if (distance < bestDistance) {
                nearest = position;
                bestDistance = distance;
            }
        }

        if (nearest === null || bestDistance > (1000 / 111320) ** 2
            || (stopIndex > 0 && nearest <= previous)) {
            throw new Error('De haltes kunnen niet betrouwbaar op de route worden geplaatst.');
        }

        positions.push(nearest);
    }

    return positions;
}

export function clipRoute(points, positions, origin, destination) {
    if (!Number.isInteger(origin) || !Number.isInteger(destination)
        || origin < 0 || destination >= positions.length || origin >= destination) {
        throw new Error('Kies een uitstaphalte die na de instaphalte ligt.');
    }

    const start = positions[origin];
    const end = positions[destination];

    return [pointAt(points, start), ...points.slice(Math.floor(start) + 1, Math.ceil(end)), pointAt(points, end)];
}
