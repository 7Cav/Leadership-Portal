import { describe, expect, it } from 'vitest';
import { missingIdentityGroups } from '../missingIdentities';

const row = (extra = {}) => ({ id: 1, rankShort: 'PFC', username: 'Ortega.M', ...extra });

describe('missingIdentityGroups', () => {
    it('groups the rows missing an identity by game, in the order met, named as the row shows them', () => {
        expect(
            missingIdentityGroups([
                row({ missingGame: 'Arma Reforger' }),
                row({ id: 2, displayName: 'SGT Vance.K', missingGame: 'Hell Let Loose' }),
                row({ id: 3 }),
                row({ id: 4, username: 'Reyes.P', missingGame: 'Arma Reforger' }),
            ]),
        ).toEqual([
            { game: 'Arma Reforger', count: 2, automatic: true, troopers: [{ id: 1, name: 'PFC Ortega.M' }, { id: 4, name: 'PFC Reyes.P' }] },
            { game: 'Hell Let Loose', count: 1, automatic: true, troopers: [{ id: 2, name: 'SGT Vance.K' }] },
        ]);
    });

    it('marks a game read by hand only when no row says its server is read', () => {
        expect(missingIdentityGroups([row({ missingGame: 'Battlefield 6', missingGameAutomatic: false })])[0].automatic).toBe(false);
        expect(
            missingIdentityGroups([row({ missingGame: 'Arma Reforger', missingGameAutomatic: false }), row({ id: 2, missingGame: 'Arma Reforger' })])[0].automatic,
        ).toBe(true);
    });

    it('is empty when everyone is linked', () => {
        expect(missingIdentityGroups([row()])).toEqual([]);
        expect(missingIdentityGroups()).toEqual([]);
    });
});
