/* {Name} → ESO-Hub link map. Names not listed here fall back to a search
   that opens the first ESO-Hub result. Add names here to give them direct links. */
window.BoardLinks = (() => {
  const slug = s => s.toLowerCase().replace(/['’]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  const HUB = 'https://eso-hub.com/en/';
  // skill line -> class/category on ESO-Hub
  const LINE = {
    "Winter's Embrace": 'warden', "Animal Companions": 'warden',
    "Siphoning": 'nightblade', "Assassination": 'nightblade',
    "Grave Lord": 'necromancer',
    "Daedric Summoning": 'sorcerer', "Storm Calling": 'sorcerer',
    "Restoring Light": 'templar', "Dawn's Wrath": 'templar', "Aedric Spear": 'templar',
    "Soldier of Apocrypha": 'arcanist', "Herald of the Tome": 'arcanist',
    "Ardent Flame": 'dragonknight', "Earthen Heart": 'dragonknight',
    "One Hand and Shield": 'weapon', "Destruction Staff": 'weapon', "Dual Wield": 'weapon', "Two Handed": 'weapon'
  };
  // skill line -> skills in it
  const SKILLS = {
    "Winter's Embrace": ["Expansive Frost Cloak", "Polar Wind"],
    "Siphoning": ["Siphoning Attacks"],
    "Grave Lord": ["Glacial Colossus", "Skeletal Archer", "Detonating Siphon"],
    "Daedric Summoning": ["Summon Charged Atronach", "Hardened Ward", "Regenerative Ward", "Bound Aegis"],
    "Storm Calling": ["Hurricane", "Critical Surge", "Ball of Lightning"],
    "Restoring Light": ["Extended Ritual", "Restoring Focus", "Radiant Aura", "Repentance", "Reviving Barrier"],
    "Dawn's Wrath": ["Radiant Glory", "Solar Barrage", "Vampire's Bane"],
    "Aedric Spear": ["Crescent Sweep"],
    "Soldier of Apocrypha": ["Runeguard of Still Waters", "Impervious Runeward", "Gibbering Shelter"],
    "Herald of the Tome": ["Cephaliarch's Flail", "Pragmatic Fatecarver", "Fulminating Rune", "Inspired Scholarship", "The Languid Eye"],
    "Assassination": ["Soul Harvest", "Incapacitating Strike"],
    "Animal Companions": ["Deep Fissure", "Blue Betty", "Bull Netch", "Wild Guardian"],
    "Ardent Flame": ["Burning Embers", "Standard of Might", "Molten Whip"],
    "One Hand and Shield": ["Shield Throw", "Power Bash", "Defensive Stance"],
    "Destruction Staff": ["Elemental Susceptibility", "Elemental Blockade", "Pulsar", "Destructive Clench", "Crushing Shock", "Elemental Rage"],
    "Dual Wield": ["Quick Cloak"],
    "Two Handed": ["Stampede"]
  };
  const CP = ["Ironclad", "Duelist's Rebuff", "Bulwark", "Focused Mending", "Boundless Vitality", "Fortified", "Rejuvenation", "Celerity",
    "Steed's Blessing", "Shield Master", "Enduring Resolve", "Bracing Anchor", "Sustained by Suffering", "Bastion", "Ward Master", "On Guard",
    "Arcane Alacrity", "Expert Evasion", "Unassailable", "Master-at-Arms", "Biting Aura", "Fighting Finesse", "Wrathful Strikes", "Exploiter",
    "Reaving Blows", "Bloody Renewal"];
  const MUNDUS = ["The Atronach", "The Lady", "The Thief"];
  const FOOD = { "Jewels of Misrule": 'delicacies' };
  const SETS = ["Baron Zaudrus", "Lucent Echoes", "War Machine", "Armor of the Trainee", "Druid's Braid", "Magma Incarnate", "Spaulder of Ruin",
    "Turning Tide", "Powerful Assault", "Void Bash", "Archdruid Devyric", "Ink-Scribe's Verve", "Saxhleel Champion", "Pearlescent Ward",
    "Xoryn's Masterpiece", "Wretched Vitality", "Crimson Oath's Rive", "Fortified Brass", "Senchal Defender", "Vestments of Olorime",
    "Tremorscale", "Encratis's Behemoth", "Nerieneth", "Slivers of the Null Arca", "Velothi Ur-Mage's Amulet", "Highland Sentinel",
    "Merciless Charge", "Tide-Born Wildstalker", "Sul-Xan's Torment", "Ansuul's Torment", "Crushing Wall", "Order's Wrath", "Deadly Strike"];
  const SK = {};
  for (const l in SKILLS) for (const s of SKILLS[l]) SK[s] = LINE[l] + '/' + slug(l) + '/' + slug(s);
  return function url(n) {
    if (SK[n]) return HUB + 'skills/' + SK[n];
    if (LINE[n]) return HUB + 'skills/' + LINE[n] + '/' + slug(n);
    if (CP.includes(n)) return HUB + 'champion-points/star/' + slug(n);
    if (MUNDUS.includes(n)) return HUB + 'mundus-stones/' + slug(n);
    if (FOOD[n]) return HUB + 'food-drinks/' + FOOD[n] + '/' + slug(n);
    if (SETS.includes(n)) return HUB + 'sets/' + slug(n);
    return 'https://duckduckgo.com/?q=' + encodeURIComponent('!ducky ' + n + ' site:eso-hub.com/en');
  };
})();
