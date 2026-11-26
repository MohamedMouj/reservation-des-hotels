import hotelService from './hotel/service';
import roomService from './room/service';
import avisService from './avis/service';
import villeService from './ville/service';
import galleryPhotoService from './galleryPhoto/service';

const gestionHotelsService = {
  getToutesHotels: (...args) => hotelService.getToutesHotels(...args),
  getHotel: (...args) => hotelService.getHotel(...args),
  getHotelAdmin: (...args) => hotelService.getHotelAdmin(...args),
  getVilles: (...args) => villeService.getVilles(...args),
  getResultatsVille: (...args) => villeService.getResultatsVille(...args),
  rechercherChambresDisponibles: (...args) => roomService.rechercherChambresDisponibles(...args),
  ajouterAvis: (...args) => avisService.ajouterAvis(...args),
  getAvis: (...args) => avisService.getAvis(...args),
  ajouterChambre: (...args) => roomService.ajouterChambre(...args),
  modifierChambre: (...args) => roomService.modifierChambre(...args),
  supprimerChambre: (...args) => roomService.supprimerChambre(...args),
  televerserPhotosHotel: (...args) => galleryPhotoService.televerserPhotosHotel(...args),
  supprimerPhotoHotel: (...args) => galleryPhotoService.supprimerPhotoHotel(...args),
  definirCouvertureHotel: (...args) => galleryPhotoService.definirCouvertureHotel(...args),
  reordonnerPhotosHotel: (...args) => galleryPhotoService.reordonnerPhotosHotel(...args),
  televerserPhotosChambre: (...args) => galleryPhotoService.televerserPhotosChambre(...args),
  supprimerPhotoChambre: (...args) => galleryPhotoService.supprimerPhotoChambre(...args),
  definirCouvertureChambre: (...args) => galleryPhotoService.definirCouvertureChambre(...args),
  reordonnerPhotosChambre: (...args) => galleryPhotoService.reordonnerPhotosChambre(...args),
  getPhotoUrl: (...args) => galleryPhotoService.getPhotoUrl(...args),
  televerserPhotos: (...args) => galleryPhotoService.televerserPhotos(...args),
  modifierPhoto: (...args) => galleryPhotoService.modifierPhoto(...args),
  ajouterHotel: (...args) => hotelService.ajouterHotel(...args),
  modifierHotel: (...args) => hotelService.modifierHotel(...args),
  supprimerHotel: (...args) => hotelService.supprimerHotel(...args),
  getStatistiques: (...args) => hotelService.getStatistiques(...args),
  rechercherHotels: (...args) => hotelService.rechercherHotels(...args),
  filterHotelsParVille: (...args) => hotelService.filterHotelsParVille(...args),
  filterHotelsParPrix: (...args) => hotelService.filterHotelsParPrix(...args),
  filterHotelsParDisponibilite: (...args) => hotelService.filterHotelsParDisponibilite(...args),
  filterHotelsParCapacite: (...args) => hotelService.filterHotelsParCapacite(...args),
  filterHotelsParType: (...args) => hotelService.filterHotelsParType(...args),
};

export default gestionHotelsService;
