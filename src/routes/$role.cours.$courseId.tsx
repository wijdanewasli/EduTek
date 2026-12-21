import { createFileRoute } from '@tanstack/react-router';
import { CourseDetail } from '@/features/edutek/courses';
import { isRole,pageHead } from '@/features/edutek/domain';
export const Route=createFileRoute('/$role/cours/$courseId')({head:()=>pageHead('Contenu du cours'),component:Page});
function Page(){const {role,courseId}=Route.useParams();return isRole(role)?<CourseDetail role={role} courseId={courseId}/>:null}
