import reservationService from './reservation/service';
import userService from './user/service';

const gestionReservations = {
  getMesReservations: (...args) => reservationService.getMesReservations(...args),
  reserver: (...args) => reservationService.reserver(...args),
  annuler: (...args) => reservationService.annuler(...args),
  getReservationsAdmin: (...args) => reservationService.getReservationsAdmin(...args),
  modifierStatut: (...args) => reservationService.modifierStatut(...args),
  getUtilisateurs: (...args) => userService.getUtilisateurs(...args),
  promouvoirAdministrateur: (...args) => userService.promouvoirAdministrateur(...args),
  getStatistiquesAdmin: (...args) => userService.getStatistiquesAdmin(...args),
};

export default gestionReservations;
