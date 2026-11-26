class Hotel {
  constructor(
    id,
    nom,
    address,
    description,
    ville,
    chambres = [],
    avis = [],
    avisCount = null,
    villeCatalogue = null,
    villeId = null,
    distanceMonumentKm = null,
    photos = []
  ) {
    this.id = id;
    this.nom = nom;
    this.address = address;
    this.description = description;
    this.ville = ville;
    this.chambres = chambres;
    this.avis = avis;
    this.avisCount = avisCount ?? avis.length;
    this.villeCatalogue = villeCatalogue;
    this.ville_id = villeId;
    this.distance_monument_km = distanceMonumentKm;
    this.photos = photos;
  }

  getNombreChambresDisponibles() {
    return this.chambres.filter((room) => room.estDisponible).length;
  }

  getTarifMoyen() {
    if (this.chambres.length === 0) return 0;
    const total = this.chambres.reduce((sum, room) => sum + Number(room.tarif_nuit), 0);
    return Math.round(total / this.chambres.length);
  }
}

export default Hotel;
