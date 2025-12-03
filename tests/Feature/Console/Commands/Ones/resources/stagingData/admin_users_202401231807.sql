INSERT INTO public.admin_users (id,name,username,"password",remember_token,created_at,updated_at,role_id,parent_admin_id,default_warehouse,password_verify) VALUES
	 (550860826135891968,'郑鹏程测试角色账号','zhengpengcheng_test_rule','$2y$10$8G798FiNPN3fhPkRzGpm3eHdx4xFaV2uhT3Uvq3L/isDFGOq2qiui',NULL,'2023-10-06 10:12:23','2023-12-03 18:28:48',536563083003432960,NULL,1,1),
	 (382392882709008384,'xiao ming','deep_rem','$2y$10$W7.mCPjh8fexZ7SVoGPyju7E.AsFfZAYsXHiFut4SXeRS.y4F3STC',NULL,'2022-06-28 13:00:55','2024-01-19 19:40:45',16,NULL,1,1),
	 (22,'new CS 1','new_customerservice_1','$2y$10$3uIJ2D.sW1nZXtduSUGKgOiR7HXAaKyylPwJaPpeCMxDJ.8tr7kF6','hjOk91trN3Ny8T4DPRFxenRc0ipNUJPq3UnkplRhwCOXHll7ayQPATrWJQbx','2020-05-12 21:28:47','2020-05-12 21:28:47',11,NULL,1,1),
	 (14,'SALES','demo_sales_test','$2y$10$kcs5lJM1lNdZ8yv/MrKwPO74BfDddqYaAR.ABXj47P1C588RX0wYO','nkQalKEnky4kVSIH2jDiKVXIPWx2MeLLnyT6ynyd2iJDtDrUqrLUz32kQX5r','2020-04-01 09:54:30','2021-06-07 15:37:12',9,NULL,1,1),
	 (13,'SALES MANAGER','demo_sales_manager_test','$2y$10$cxD0Ph8aJgEBvcqXWeKqa.uqAOKdah0RUB8XJzFXz.EgD5sawy7JK','VndNOXCO0VcxyJC4q0yHl4w6KA0sElWoxrp4lGA1b5g2IAjMoIbpFxOKzOXi','2020-04-01 09:54:03','2020-04-01 10:01:59',8,NULL,1,1),
	 (20,'RISK MANAGEMENT','demo_risk_management_test','$2y$10$QnBhbfp.OEmgAj.V3RGwr.Gd51Vlg7aNlthcIOO8m.cCkwgVaANFS','SgZmHMCCaKbt2BC5L4qohyqM9HPpTFbhoMzkJhwkJ8ORlu1W7Ie8eNMRFiWy','2020-04-01 09:58:50','2020-04-01 10:04:38',15,NULL,1,1),
	 (18,'OPERATION','demo_operation_test','$2y$10$U9OkYTSp32Fb8n.KDyvxNe4mP0jPnNwaN.NG7DZvgYyJR5VsALYLm','jXkiWuQ9tHvJ1zlRx9Zc5B9SiFXfuCrk4rNmTEIoTgw5UtYTqwDSpyRDSm0s','2020-04-01 09:57:26','2020-04-01 10:04:06',13,NULL,1,1),
	 (7,'demo','demo_zipto','$2y$10$yyQASlj0jMNe/mzQ./DL5.VtM8BOEJ3kFKwJHy1Cv0dTTgAbVKYeS','YaYTzfdnZJnAEeMSoBRnlTxAR6AFu2B4gmcIRPECuDAaxTr2ZVt82Rp72jWn','2018-07-05 10:05:00','2021-10-01 23:33:21',7,NULL,1,1),
	 (12,'ADMIN','demo_admin_test','$2y$10$woPfY.3Iv0Wm.BGjz34dkOdXrQmDovpppOVd3wJkQrqc0XJRY1PIS',NULL,'2020-04-01 09:52:37','2020-04-01 09:52:37',7,NULL,1,1),
	 (10,'deep test','deep_test','$2y$10$1xn54Kof18ovP1gMqwqUGuZtrai0zrT3jdeobl6BRvKPAQ570M2Zu','JAbm43f0L7ssjjN93F6cpMbnccwCOFhgDZsbXkXgl2J1taG6KWf2xba1zKKf','2020-03-26 19:59:55','2021-10-01 23:34:18',7,NULL,1,1);
INSERT INTO public.admin_users (id,name,username,"password",remember_token,created_at,updated_at,role_id,parent_admin_id,default_warehouse,password_verify) VALUES
	 (19,'ACCOUNTING','demo_accounting_test','$2y$10$BoWMf5jtuEf56G/84Cc7p.fFO3l8BV29D0gfsjKP2MXCcrYUu79ti','D24338ityTJg00UzFK2Ty4qE9bg3Akgl7YOafgu4qT91PeoVw3msw5vaHojQ','2020-04-01 09:58:15','2020-04-01 10:04:23',14,NULL,1,1),
	 (23,'new CS 2','new_customerservice_2','$2y$10$mu.HHgVWlbnYLTiT6sMVDu42/nflzreqq7p4VcPKhnvLdGJtmhsbK',NULL,'2020-05-12 21:29:11','2020-05-12 21:29:11',11,NULL,1,1),
	 (6,'Xiaodong','xiaodong','$2y$10$GcwgeTf6jsEowpc.YbLzGufVzwB4s5ThL8qxpEB5Pc42UbSZ0OtQq','4JPO916Khto8qEmjxdIiIAUrlfDW98V6wEpe6RE8RpzUIsxZGRRWZLcMbCR9','2018-04-13 10:49:36','2021-10-01 23:35:20',7,NULL,1,1),
	 (328008555003117568,'测试雪花id-管理员','测试雪花id-管理员','$2y$10$G6uCxQC3RF58KXzmNbS5zO5tVg77rQoA3J3mDD5IeAic.BiGMTWdm',NULL,'2022-01-29 11:17:01','2022-01-29 11:17:01',4,NULL,2,1),
	 (382099829884588032,'adminjo1','adminjo1','$2y$10$oeLld70Es3bjo1jO2F/vWuLiJeWBLHOIT/wsdZMgWfyFXw/KyubNC',NULL,'2022-06-27 17:36:26','2022-06-27 17:36:26',7,NULL,2,1),
	 (382824736163500032,'bulk_scatter','bulk_scatter','$2y$10$diesBIr.C9NXXCsO3byzEuAz61vmf8smlDvpmtoxC3EJEg4S6TBp2',NULL,'2022-06-29 17:36:57','2022-06-29 17:36:57',382823309009620992,NULL,1,1),
	 (356800768029888512,'测试客户经理','deepkhjl','$2y$10$ud7e/d/3G09sprTzcxKb4euXVNs7iTBEDjsT2IXhTtUyADzzWdDd6',NULL,'2022-04-18 22:07:00','2022-04-18 22:07:00',4,NULL,1,1),
	 (383839580752842752,'bulk_scatter_2','bulk_scatter_2','$2y$10$ehk5.gKU92vyr2u6ik0ZPe0NjIAuEdqqFx2q82YRTOXYrxLuyM2ci',NULL,'2022-07-02 12:49:35','2022-07-02 12:49:35',382823309009620992,NULL,1,1),
	 (383845345341345792,'bulk_scatter_3','bulk_scatter_3','$2y$10$4DCuRdaQ4p/iLiXQKbAvnewOppLpsekFcIeTvwRSHn1DYf8XiXHO.',NULL,'2022-07-02 13:12:29','2022-07-02 13:33:42',382823309009620992,NULL,1,1),
	 (383856316235517952,'bulk_scatter_4','bulk_scatter_4','$2y$10$e6aQrBOSD2EA3IJUjhzRwestd2FgtevhtPOUTeTwikaJE/2T18rDi',NULL,'2022-07-02 13:56:05','2022-07-02 13:56:05',382823309009620992,NULL,1,1);
INSERT INTO public.admin_users (id,name,username,"password",remember_token,created_at,updated_at,role_id,parent_admin_id,default_warehouse,password_verify) VALUES
	 (357805250054328320,'测试管理员A','deeptesta','$2y$10$xuv5Tu7jaBaWbMl0ndvkTOK5lUihbotg6YZnQLJmy.SL0UZQ3RylW',NULL,'2022-04-21 16:38:27','2022-07-12 18:18:22',357804950463582208,NULL,1,1),
	 (16,'CUSTOMER SERVICE','demo_cs_test','$2y$10$h8Ud73CPhzFQMpsiK4CyUeI4A1f2j1L1Zfz9wgqtpAjylqmLvWd/a','ZEb98dmteD9fGLDr8f4isLPmOkAJ0KyOQjyeOgZlQDg5je3SNbYrsMxNiWP5','2020-04-01 09:56:16','2022-07-12 18:18:23',11,NULL,1,1),
	 (468977065362853888,'郑鹏程','pengcheng.zheng','$2y$10$LBPl1K1ms4Ol0rkhoaYyq.eCh1kaX27QzlwvO2LjDvDc3IlojtcSW',NULL,'2023-02-22 11:15:33','2023-09-21 22:55:59',16,NULL,1,1),
	 (501782830855098368,'account_test','account_test','$2y$10$2i6jNwIygLEG6s3wjB/gj.OFgeviaal5SHr4c9UHvdpzZmTwHnHvK',NULL,'2023-05-23 23:53:57','2023-05-23 23:53:57',14,NULL,2,1),
	 (5,'James','james_illusion','$2y$10$eqm0su03mAPD9C.H6./Q6.QA40IxYwYMyk63X73WtzTPcKbDnooFa','klCMaNn16kM1kwvACwnSTaqpKrEy6RqflbNex33A0TLDM7fRPfkHi6hYZwez','2018-04-13 10:47:42','2022-09-23 07:16:14',16,NULL,1,1),
	 (399399176804372480,'admin-joshua','admin-joshua','$2y$10$DrzoYONkaLO2He4FlN3kOO9fnSM79eub6gNGBcVakj03o2N5m9DIe',NULL,'2022-08-14 11:17:52','2022-09-09 18:05:23',357804950463582208,NULL,2,1),
	 (17,'OPERATION MANAGER','demo_operation_manager_test','$2y$10$5mLAXlOzSbAKXmP/T97EjeWbLfIg6eGwG4qwr.olmFrkubsTqaoj6','cmpD0Lu4o2YBxlZk2DTDWgqoZ1RqXMQSEPihh5GMjf0ptSHMn8m8kBuingbK','2020-04-01 09:56:52','2023-10-06 04:15:00',16,NULL,1,1),
	 (440402688010752000,'郭瑞超','ruichao.guo','$2y$10$Xu7feKTlMLsB3cziM/IFnOAtnocerfuIhURGLGPsuKh0Dj/nU1sx6',NULL,'2022-12-05 14:51:11','2023-10-07 13:53:24',16,NULL,1,1),
	 (475902338264076288,'Demo_trucking1','Demo_trucking1','$2y$10$pNOvW5Gvma4fEUYplVGcc.oBGr6gvgTESMzPMeg3sBjDGfk1DMm1S',NULL,'2023-03-13 13:54:07','2023-03-15 18:17:05',16,NULL,2,1),
	 (15,'CS MANAGER','demo_cs_manager_test','$2y$10$Wzp0ombIwZl0vuVrqCJwNewTGPO5m3exdYpaaCXioy8t8nlyumKXq','hUAMxGBSJLPQYi3gHKg8CWjIEcFeVril19nx4leOieaQfmnODFXsogLxNynA','2020-04-01 09:55:09','2023-02-16 16:28:27',10,NULL,2,1);
INSERT INTO public.admin_users (id,name,username,"password",remember_token,created_at,updated_at,role_id,parent_admin_id,default_warehouse,password_verify) VALUES
	 (11,'ROOT','demo_root_test','$2y$10$gvmbhy6nT2iIRUeGMrFueeMo6kcEJ2lO0PiujvwrWHvRT6FXxs.7q','Kct6jLRKTVwGZiuneTVtjMDU7q0AXJU5ZNY1MoXN0VwpkVJdg6IwXQchKXfb','2020-04-01 09:52:03','2023-02-24 11:04:12',16,NULL,2,1),
	 (528102758918787072,'新权限测试管理员','newAclTestAdmin','$2y$10$PD2C/9pQtShc/i3S5JuEQ.zZodXQg2oIOxsNJkhn7.4Xc.mm/lJHq',NULL,'2023-08-04 14:59:57','2023-08-04 15:08:44',528102201030217728,NULL,2,1),
	 (469428389590208512,'程继明','jiming.cheng','$2y$10$tb7HD6kKEougSUDdw7DxTuzvMbgTWApm5ju0N8//ivjFnqVDhB5Da',NULL,'2023-02-23 17:08:57','2023-04-07 16:45:38',16,NULL,1,1),
	 (3,'deep','deepdevelop','$2y$10$9RSKD7YsET65dMQpi0JwtOKgAAm.NQTKUC62t4pxa35i993Tqbby.','KCAExp3Q3s5OLY3P7Mzzzx3AQQ7gto7ODSflc9RGMFiy3e41Wxcd1Pfw0wCW','2017-06-25 17:32:21','2023-10-27 17:38:58',16,NULL,1,1),
	 (395048500603260928,'wuhuaji','wuhuaji','$2y$10$mr/CIsq.2AM0Ut95OGWDD.Bk2ubCj61/YKlsaNhZ1c13UHoJqSQf6',NULL,'2022-08-02 11:09:50','2023-09-04 22:35:56',16,NULL,1,1),
	 (380535545375363072,'祝融','rong.zhu','$2y$10$wDz89HYJJVLFVK53CbsPfeNd3O.zwf/wJ1EwgWpbGBvSm12Yjo5Ni',NULL,'2022-06-23 10:00:32','2023-04-20 10:00:53',16,NULL,1,1),
	 (528118939260162048,'新版权限测试管理员2','newAclTestAdmin2','$2y$10$3G1mcJfdJMKSopP7IpPMy.tK7I6eh0z0k1G63pU5nd1am//iaBXxe',NULL,'2023-08-04 16:04:15','2023-08-04 16:17:26',528102201030217728,NULL,2,0),
	 (357723293341585408,'zl315','zl315','$2y$10$d86Pba4IVIaGz/UkMylA/etAmbSLGcEAcGrvmfYniqVm2vn9lYKh2',NULL,'2022-04-21 11:12:47','2023-11-19 17:43:27',16,NULL,1,1),
	 (468976975084654592,'王兴辉','xinghui.wang','$2y$10$QO0N6W38e.DwgxS2/2HTCe4TDvv6d7b0LHQGX3u7ZSBbMDJ2yZ4OO',NULL,'2023-02-22 11:15:12','2024-01-15 10:59:10',16,NULL,1,1);
