// The regiment is written 7Cav on screen; its callsign stays 7CAV in the data. Every other callsign shows as stored.
export const REGIMENT_CALLSIGN = '7CAV';

export function shownCallsign(callsign) {
    return callsign === REGIMENT_CALLSIGN ? '7Cav' : callsign;
}
