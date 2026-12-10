export function normalizePetName(name) {
  return String(name || '')
    .normalize('NFKC')
    .trim()
    .replace(/\s+/g, ' ')
    .toLowerCase();
}

export function findPetByName(pets, candidateName) {
  const normalizedName = normalizePetName(candidateName);
  if (!normalizedName) return undefined;
  return pets.find((pet) => normalizePetName(pet.name) === normalizedName);
}

export function isSamePet(existingPet, candidatePet) {
  const existingType = String(existingPet?.type || '').trim().toLowerCase();
  const candidateType = String(candidatePet?.type || '').trim().toLowerCase();
  const candidateName = normalizePetName(candidatePet?.name);

  return (
    candidateName !== '' &&
    existingType !== '' &&
    existingType === candidateType &&
    normalizePetName(existingPet?.name) === candidateName
  );
}
