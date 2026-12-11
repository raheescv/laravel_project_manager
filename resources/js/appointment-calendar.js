import '../css/appointment-calendar.css'
import CalendarApp from './components/AppointmentCalendar/CalendarApp.vue'
import { mountVueApp } from './utils/createVueApp.js'

mountVueApp(CalendarApp, 'appointment-calendar-app')
