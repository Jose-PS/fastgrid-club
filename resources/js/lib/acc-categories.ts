const BASE_GAME_CATEGORIES = ['GT3', 'FreeForAll'];

export function isDlcCategory(category: string): boolean {
    return !BASE_GAME_CATEGORIES.includes(category);
}
